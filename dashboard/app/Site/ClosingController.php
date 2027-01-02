<?php

namespace App\Site;

use App\Models\User;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/* "Cancelled & closed" of the admin: a list for the students, one for the teachers and one for the courses. To close
   something: a code in the email of the admin (ClosingCode.php), then the page that asks why. And "Open again" */
class ClosingController
{
    public function index(Request $request, string $group = 'students'): View
    {
        $kinds = Closing::GROUPS[$group][2];
        $role = ['students' => 'student', 'teachers' => 'instructor'][$group] ?? null;
        $isPast = $request->query('show') === 'past';
        $find = $request->query('find');
        $find = is_string($find) ? mb_substr(trim($find), 0, 100) : '';

        return view('site.website.closings', [
            'isPast' => $isPast,
            'find' => $find,
            'group' => $group,
            'people' => $role ? $this->findPeople($role, $find) : null,
            'rolls' => DB::table('site_rolls')->pluck('roll', 'user_id'),
            'closings' => Closing::query()->whereIn('kind', $kinds)->when($isPast, fn ($query) => $query->whereNotNull('reopened_at')->latest('reopened_at'), fn ($query) => $query->whereNotNull('active_key')->latest('id'))->paginate(30)->withQueryString(),
            'counts' => Closing::whereNotNull('active_key')->pluck('kind')->countBy(fn ($kind) => Closing::groupOf($kind)),
        ]);
    }

    /* GET /closings/create/{kind}/{id}: first the code */
    public function create(Request $request, string $kind, int $id): View
    {
        $item = Closing::find($kind, $id) ?? abort(404);
        $group = Closing::groupOf($kind);
        if (! ClosingCode::isDone($kind, $id)) {
            return view('site.website.closing-code', [
                'kind' => $kind, 'id' => $id, 'group' => $group, 'title' => Closing::titleOf($kind, $item),
                'isSent' => ClosingCode::isSent($request->user(), $kind, $id), 'email' => ClosingCode::hide($request->user()->email),
            ]);
        }
        $count = Closing::enrolments($kind, $item)->count();

        return view('site.website.closing-form', [
            'kind' => $kind, 'id' => $id, 'group' => $group, 'title' => Closing::titleOf($kind, $item), 'count' => $count,
            'choices' => $count ? Closing::CHOICES[$kind] ?? [] : [],
            'targets' => $kind === 'batch' ? Closing::targets($item, $count) : collect(),
        ]);
    }

    public function send(Request $request, string $kind, int $id): RedirectResponse
    {
        $item = Closing::find($kind, $id) ?? abort(404);
        $problem = [
            'wait' => AdminLanguage::pick('একটু আগেই কোড পাঠানো হয়েছে। এক মিনিট পরে আবার চেষ্টা করুন।', 'A code was sent just now. Please try again in a minute.'),
            'mail' => AdminLanguage::pick('ইমেইল পাঠানো যায়নি। SMTP সেটিংস দেখে আবার চেষ্টা করুন।', 'The email was not sent. Look at the SMTP settings and try again.'),
        ][ClosingCode::send($request->user(), $kind, $id, Closing::titleOf($kind, $item))] ?? null;
        $back = redirect()->route('admin.website.closings.create', [$kind, $id]);

        return $problem ? $back->withErrors(['code' => $problem]) : $back;
    }

    public function check(Request $request, string $kind, int $id): RedirectResponse
    {
        Closing::find($kind, $id) ?? abort(404);
        $code = $request->input('code');
        $code = is_string($code) ? strtr(trim($code), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']) : '';
        $back = redirect()->route('admin.website.closings.create', [$kind, $id]);

        return ClosingCode::check($request->user(), $kind, $id, $code) ? $back : $back->withErrors([
            'code' => AdminLanguage::pick('কোডটি মেলেনি বা সময় শেষ। আবার লিখুন, অথবা নতুন কোড নিন।', 'The code is wrong or too old. Try again, or get a new one.'),
        ]);
    }

    public function store(Request $request, string $kind, int $id): RedirectResponse
    {
        $item = Closing::find($kind, $id) ?? abort(404);
        if (! ClosingCode::isDone($kind, $id)) {
            return redirect()->route('admin.website.closings.create', [$kind, $id])->withErrors([
                'code' => AdminLanguage::pick('কোডের সময় শেষ, নতুন কোড নিন', 'The code is too old, get a new one'),
            ])->withInput();
        }
        $count = Closing::enrolments($kind, $item)->count();
        $choices = Closing::CHOICES[$kind] ?? null;
        $targets = $kind === 'batch' ? Closing::targets($item, $count) : collect();
        $form = $request->validate([
            'reason' => 'required|string|max:1000',
            'choice' => [$choices && $count ? 'required' : 'nullable', Rule::in($choices ?? [])],
            'target' => ['nullable', 'required_if:choice,move', Rule::in($targets->pluck('id')->all())],
        ], [
            'reason.required' => AdminLanguage::pick('কারণ লিখুন', 'Please write the reason'),
            'choice.*' => AdminLanguage::pick('শিক্ষার্থীদের কী হবে, বেছে নিন', 'Choose what happens to the students'),
            'target.*' => AdminLanguage::pick('নতুন ব্যাচ বেছে নিন', 'Choose the new batch'),
        ]);
        $choice = $choices ? ($count ? $form['choice'] : end($choices)) : null;
        try {
            $closing = Closing::close($kind, $item, trim($form['reason']), $choice, $choice === 'move' ? $targets->firstWhere('id', (int) $form['target']) : null);
        } catch (UniqueConstraintViolationException) {
            $closing = null; // pressed twice
        }
        $closing && ClosingCode::forget();
        $closing
            ? ToastMagic::success(AdminLanguage::pick('হয়ে গেছে। এখান থেকে আবার চালু করা যাবে।', 'Done. You can open it again here.'))
            : ToastMagic::error(AdminLanguage::pick('হয়নি, আবার চেষ্টা করুন', 'It did not work, please try again'));

        if ($left = $closing?->countLeft()) {
            ToastMagic::warning(AdminLanguage::pick("$left জন শিক্ষার্থীর ভর্তি বাতিল হয়নি। \"শিক্ষার্থী ও রোল\" পেজ থেকে বাদ দিন।", "$left students are still in. Take them out on \"Students and rolls\"."));
        }

        return redirect()->route('admin.website.closings', ['group' => Closing::groupOf($kind)]);
    }

    public function reopen(Closing $closing): RedirectResponse
    {
        abort_if($closing->active_key === null, 404);
        $closing->reopen()
            ? ToastMagic::success(AdminLanguage::pick('আবার চালু হয়েছে', 'It is open again'))
            : ToastMagic::error(AdminLanguage::pick('সবটা ফেরানো যায়নি। ব্যাচ হলে আগে তার কোর্স চালু করুন, নয়তো আবার চেষ্টা করুন।', 'Not everything came back. For a batch open its course first, or try again.'));

        return back();
    }

    /* Without a search the newest ones */
    private function findPeople(string $role, string $find)
    {
        $like = '%'.addcslashes($find, '%_\\').'%';

        return User::where('role', $role)
            ->when($find !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhereIn('id', DB::table('site_rolls')->where('roll', 'like', $like)->select('user_id'))))
            ->whereNotIn('id', Closing::ids($role === 'student' ? 'student' : 'teacher'))
            ->latest('id')->limit(20)->get();
    }
}
