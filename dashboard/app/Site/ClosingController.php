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

/* "Cancelled & closed" of the admin: the list, the page that asks why, and "Open again" */
class ClosingController
{
    public function index(Request $request): View
    {
        $isPast = $request->query('show') === 'past';
        $find = $request->query('find');
        $find = is_string($find) ? mb_substr(trim($find), 0, 100) : '';

        return view('site.website.closings', [
            'isPast' => $isPast,
            'find' => $find,
            'people' => mb_strlen($find) > 1 ? $this->findPeople($find) : null,
            'rolls' => DB::table('site_rolls')->pluck('roll', 'user_id'),
            'closings' => Closing::query()->when($isPast, fn ($query) => $query->whereNotNull('reopened_at')->latest('reopened_at'), fn ($query) => $query->whereNotNull('active_key')->latest('id'))->paginate(30)->withQueryString(),
            'count' => Closing::whereNotNull('active_key')->count(),
        ]);
    }

    /* GET /closings/create/{kind}/{id} */
    public function create(string $kind, int $id): View
    {
        $item = Closing::find($kind, $id) ?? abort(404);
        $count = Closing::enrolments($kind, $item)->count();

        return view('site.website.closing-form', [
            'kind' => $kind, 'id' => $id, 'title' => Closing::titleOf($kind, $item), 'count' => $count,
            'choices' => $count ? Closing::CHOICES[$kind] ?? [] : [],
            'targets' => $kind === 'batch' ? Closing::targets($item, $count) : collect(),
        ]);
    }

    public function store(Request $request, string $kind, int $id): RedirectResponse
    {
        $item = Closing::find($kind, $id) ?? abort(404);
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
        $closing
            ? ToastMagic::success(AdminLanguage::pick('হয়ে গেছে। এখান থেকে আবার চালু করা যাবে।', 'Done. You can open it again here.'))
            : ToastMagic::error(AdminLanguage::pick('হয়নি, আবার চেষ্টা করুন', 'It did not work, please try again'));

        if ($left = $closing?->countLeft()) {
            ToastMagic::warning(AdminLanguage::pick("$left জন শিক্ষার্থীর ভর্তি বাতিল হয়নি। \"শিক্ষার্থী ও রোল\" পেজ থেকে বাদ দিন।", "$left students are still in. Take them out on \"Students and rolls\"."));
        }

        return redirect()->route('admin.website.closings');
    }

    public function reopen(Closing $closing): RedirectResponse
    {
        abort_if($closing->active_key === null, 404);
        $closing->reopen()
            ? ToastMagic::success(AdminLanguage::pick('আবার চালু হয়েছে', 'It is open again'))
            : ToastMagic::error(AdminLanguage::pick('সবটা ফেরানো যায়নি। ব্যাচ হলে আগে তার কোর্স চালু করুন, নয়তো আবার চেষ্টা করুন।', 'Not everything came back. For a batch open its course first, or try again.'));

        return back();
    }

    private function findPeople(string $find)
    {
        $like = '%'.addcslashes($find, '%_\\').'%';

        return User::whereIn('role', ['student', 'instructor'])
            ->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhereIn('id', DB::table('site_rolls')->where('roll', 'like', $like)->select('user_id')))
            ->whereNotIn('id', Closing::ids('student'))->whereNotIn('id', Closing::ids('teacher'))
            ->orderBy('name')->limit(20)->get();
    }
}
