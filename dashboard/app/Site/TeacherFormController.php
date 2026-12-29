<?php

namespace App\Site;

use App\Models\User;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/* The application of a new teacher: the teacher sends it, the admin reads it on the page of the teacher
   (AddTeacherForm.php) and chooses what the form asks for */
class TeacherFormController
{
    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

    private const MOST_MB = 5;

    private const MOST_DOCUMENTS = 6;

    /* GET /instructor/application */
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->is_approved) {
            return redirect()->route('instructor.dashboard');
        }
        $form = TeacherForm::where('user_id', $user->id)->first();
        $settings = TeacherForm::settings();

        return view('site.teacher-application', [
            'user' => $user,
            'form' => $form,
            'documents' => $settings['documents'],
            'reason' => $user->rejection_reason,
            // After a "no" the teacher can repair it and send it again
            'canSend' => $settings['isOn'] && (! $form || $user->rejection_reason !== null),
            'mostMb' => self::MOST_MB,
        ]);
    }

    /* POST /instructor/application */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        ['isOn' => $isOn, 'documents' => $documents] = TeacherForm::settings();
        $old = TeacherForm::where('user_id', $user->id)->first();
        if ($user->is_approved || ! $isOn || ($old && $user->rejection_reason === null)) {
            return redirect()->route('instructor.application'); // sent already, in another tab
        }

        $form = $this->read($request, $documents);
        $files = $this->store($form['files'] ?? [], $documents);
        try {
            DB::transaction(function () use ($user, $form, $files) {
                TeacherForm::updateOrCreate(['user_id' => $user->id], [
                    'full_name' => $form['full_name'], 'nid' => $form['nid'], 'files' => $files, 'sent_at' => now(),
                ]);
                $user->update(['rejection_reason' => null]); // back in "Pending Instructors"
            });
        } catch (Throwable $error) {
            Storage::disk(TeacherForm::DISK)->delete(array_column($files, 'path'));
            throw $error;
        }
        Storage::disk(TeacherForm::DISK)->delete(array_column($old->files ?? [], 'path'));
        OfficeNotice::teacherForm($user);

        return redirect()->route('instructor.application');
    }

    /* GET /admin/instructor-form/{form}/files/{number} */
    public function file(TeacherForm $form, int $number): Response
    {
        $file = $form->files[$number] ?? abort(404);
        $disk = Storage::disk(TeacherForm::DISK);
        abort_unless($disk->exists($file['path']), 404);

        return $disk->response($file['path'], $file['name'], [
            'Content-Type' => self::TYPES[strtolower(pathinfo($file['path'], PATHINFO_EXTENSION))] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /* GET /admin/instructor-form */
    public function edit(): View
    {
        return view('site.website.teacher-form', ['settings' => TeacherForm::settings(), 'most' => self::MOST_DOCUMENTS]);
    }

    /* PUT /admin/instructor-form */
    public function update(Request $request): RedirectResponse
    {
        $request->validate(['documents' => 'nullable|string|max:1000']);
        $lines = array_map(fn ($line) => trim(preg_replace('/\s+/u', ' ', $line)), preg_split('/\R/u', (string) $request->input('documents')));
        $documents = array_values(array_unique(array_filter($lines, fn ($line) => $line !== '')));
        if (count($documents) > self::MOST_DOCUMENTS || max([0, ...array_map('mb_strlen', $documents)]) > 60) {
            throw ValidationException::withMessages(['documents' => AdminLanguage::pick(
                'সর্বোচ্চ ৬টি নাম, প্রতিটি ৬০ অক্ষরের মধ্যে।', 'At most 6 names, each of at most 60 letters.',
            )]);
        }
        TeacherForm::saveSettings($request->boolean('isOn'), $documents);
        ToastMagic::success(AdminLanguage::pick('সেভ হয়েছে', 'Saved'));

        return redirect()->route('admin.instructor-form.edit');
    }

    private function read(Request $request, array $documents): array
    {
        $nid = strtr((string) $request->string('nid'), array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        $request->merge(['nid' => str_replace([' ', '-'], '', $nid)]);

        $rules = [
            'full_name' => 'required|string|min:3|max:100',
            'nid' => ['required', 'regex:/^(\d{10}|\d{13}|\d{17})$/D'],
        ];
        $types = implode(',', array_keys(self::TYPES));
        foreach (array_keys($documents) as $number) {
            $rules["files.$number"] = "required|file|extensions:$types|mimes:$types|max:".self::MOST_MB * 1024;
        }

        return $request->validate($rules, [
            'nid.regex' => 'An NID number has 10, 13 or 17 digits.',
            'files.*.required' => 'Please choose this file.',
            'files.*.extensions' => 'Only a JPG, PNG or PDF file.',
            'files.*.mimes' => 'Only a JPG, PNG or PDF file.',
            'files.*.max' => 'At most '.self::MOST_MB.' MB.',
            'files.*.uploaded' => 'The file did not arrive. At most '.self::MOST_MB.' MB.',
        ], ['full_name' => 'full name', 'nid' => 'NID number']);
    }

    private function store(array $files, array $documents): array
    {
        $stored = [];
        foreach ($documents as $number => $title) {
            $file = $files[$number];
            $stored[] = [
                'title' => $title,
                'name' => mb_substr(preg_replace('/[\x00-\x1f\/\\\\"%]+/u', ' ', $file->getClientOriginalName()) ?? 'file', -150),
                'size' => $file->getSize(),
                'path' => $file->store(TeacherForm::FOLDER, TeacherForm::DISK) ?: throw new RuntimeException('The file was not saved'),
            ];
        }

        return $stored;
    }
}
