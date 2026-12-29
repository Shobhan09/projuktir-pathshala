<?php

namespace App\Site;

use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/* The name, NID number and documents of a new teacher, for the review. The admin can turn the form off and chooses the
   documents. The number is encrypted in the database, and the files are never open to the public */
class TeacherForm extends Model
{
    public const DISK = 'local';

    public const FOLDER = 'site-teacher-forms';

    private const SETTING = 'site_teacher_form';

    private const DEFAULTS = ['isOn' => true, 'documents' => ['NID (front side)', 'NID (back side)', 'CV']];

    protected $table = 'site_teacher_forms';

    protected $guarded = ['id'];

    protected $hidden = ['nid'];

    protected $casts = ['nid' => 'encrypted', 'files' => 'array', 'sent_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(fn (TeacherForm $form) => Storage::disk(self::DISK)->delete(array_column($form->files, 'path')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{isOn: bool, documents: string[]} */
    public static function settings(): array
    {
        return (PlatformSetting::where('key', self::SETTING)->first()?->payload['value'] ?? []) + self::DEFAULTS;
    }

    public static function saveSettings(bool $isOn, array $documents): void
    {
        PlatformSetting::updateOrCreate(
            ['key' => self::SETTING],
            ['group' => 'site', 'type' => 'array', 'payload' => ['value' => ['isOn' => $isOn, 'documents' => $documents]]]
        );
    }

    public static function isOn(): bool
    {
        return self::settings()['isOn'];
    }

    /* Where the application is: [text, colour of the badge] */
    public static function stateOf(User $teacher, ?self $form): array
    {
        return match (true) {
            ! $teacher->hasVerifiedEmail() => ['Email not confirmed', 'light'],
            $form !== null => ['Form sent', 'success'],
            self::isOn() => ['Form not sent yet', 'secondary'],
            default => ['Email confirmed', 'success'],
        };
    }
}
