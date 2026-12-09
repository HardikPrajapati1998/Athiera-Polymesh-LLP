<?php

namespace App\Modules\HRMS\Services;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Modules\HRMS\Models\Setting;
use App\Modules\HRMS\Support\NotificationTypes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Central HRMS configuration. Every value has a documented default, so the module works before anything is saved,
 * and business rules (notice period, claim limits, reminder windows, wording) live here instead of in code.
 */
class SettingsService
{
    /** Document-number sequences whose prefix and padding HR may change. */
    public const SEQUENCES = [
        'employee' => ['label' => 'Employee ID', 'prefix' => 'EMP-', 'padding' => 5],
        'candidate' => ['label' => 'Candidate', 'prefix' => 'CAN-', 'padding' => 5],
        'requisition' => ['label' => 'Job requisition', 'prefix' => 'REQ-', 'padding' => 4],
        'expense' => ['label' => 'Expense claim', 'prefix' => 'EXP-', 'padding' => 6],
        'relieving-letter' => ['label' => 'Relieving letter', 'prefix' => 'RL-', 'padding' => 5],
        'experience-letter' => ['label' => 'Experience letter', 'prefix' => 'EL-', 'padding' => 5],
        'training-certificate' => ['label' => 'Training certificate', 'prefix' => 'TC-', 'padding' => 6],
    ];

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @return array<string, array{group: string, label: string, type: string, default: mixed, min?: int, max?: int, help: string}>
     */
    public function definitions(): array
    {
        return [
            'separation.notice_days' => ['group' => 'Separation', 'label' => 'Notice period (days)', 'type' => 'integer', 'default' => 30, 'min' => 0, 'max' => 365, 'help' => 'Applied to new resignations.'],
            'expense.max_age_days' => ['group' => 'Expenses', 'label' => 'Claim window (days)', 'type' => 'integer', 'default' => 90, 'min' => 1, 'max' => 730, 'help' => 'How old an expense may be when it is claimed.'],
            'expense.max_receipts' => ['group' => 'Expenses', 'label' => 'Receipts per claim', 'type' => 'integer', 'default' => 5, 'min' => 1, 'max' => 20, 'help' => 'Maximum receipt files on one claim.'],
            'leave.max_attachments' => ['group' => 'Leave', 'label' => 'Attachments per application', 'type' => 'integer', 'default' => 3, 'min' => 1, 'max' => 10, 'help' => 'Supporting documents (for example a medical certificate) on one leave application.'],
            'attendance.correction_window_days' => ['group' => 'Attendance', 'label' => 'Correction window (days)', 'type' => 'integer', 'default' => 31, 'min' => 1, 'max' => 365, 'help' => 'How far back an attendance correction may be requested.'],
            'documents.reminder_days' => ['group' => 'Documents', 'label' => 'Expiry reminder window (days)', 'type' => 'integer', 'default' => 30, 'min' => 1, 'max' => 365, 'help' => 'Employees and managers are reminded this many days before expiry.'],
            'notifications.email_enabled' => ['group' => 'Notifications', 'label' => 'Send email notifications', 'type' => 'boolean', 'default' => true, 'help' => 'In-app notifications are always sent.'],
        ];
    }

    public function get(string $key): mixed
    {
        $definition = $this->definitions()[$key] ?? null;
        abort_if($definition === null, 500, "Unknown HRMS setting {$key}.");
        $stored = $this->load();

        return array_key_exists($key, $stored) ? $stored[$key] : $definition['default'];
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /**
     * Wording for a notification type, with HR's overrides applied.
     *
     * @return array{title: string, message: string}
     */
    public function template(string $type): array
    {
        $default = NotificationTypes::all()[$type];
        $custom = $this->load()['notifications.templates'][$type] ?? [];

        return ['title' => filled($custom['title'] ?? null) ? $custom['title'] : $default['title'], 'message' => filled($custom['message'] ?? null) ? $custom['message'] : $default['message']];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $stored = $this->load();
        $values = [];

        foreach ($this->definitions() as $key => $definition) {
            $values[] = [...$definition, 'key' => $key, 'value' => array_key_exists($key, $stored) ? $stored[$key] : $definition['default']];
        }

        $sequences = [];

        foreach (self::SEQUENCES as $key => $default) {
            $row = DB::table('hrms_number_sequences')->where('key', $key)->first();
            $sequences[] = ['key' => $key, 'label' => $default['label'], 'prefix' => $row->prefix ?? $default['prefix'], 'padding' => (int) ($row->padding ?? $default['padding']), 'next_number' => (int) ($row->next_number ?? 1), 'example' => ($row->prefix ?? $default['prefix']).str_pad((string) ($row->next_number ?? 1), (int) ($row->padding ?? $default['padding']), '0', STR_PAD_LEFT)];
        }

        $templates = [];

        foreach (NotificationTypes::all() as $type => $info) {
            $templates[] = ['type' => $type, 'label' => $info['label'], 'placeholders' => $info['placeholders'], 'default' => ['title' => $info['title'], 'message' => $info['message']], 'current' => $this->template($type)];
        }

        return ['settings' => $values, 'sequences' => $sequences, 'templates' => $templates];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array{title?: string|null, message?: string|null}>  $templates
     */
    public function update(User $actor, array $values, array $templates = []): void
    {
        $definitions = $this->definitions();
        $errors = [];

        foreach ($values as $key => $value) {
            $definition = $definitions[$key] ?? null;

            if ($definition === null) {
                $errors["values.{$key}"] = 'Unknown setting.';
            } elseif ($definition['type'] === 'integer' && (! is_numeric($value) || (int) $value != $value || $value < $definition['min'] || $value > $definition['max'])) {
                $errors["values.{$key}"] = "{$definition['label']} must be a whole number between {$definition['min']} and {$definition['max']}.";
            } elseif ($definition['type'] === 'boolean' && ! is_bool($value)) {
                $errors["values.{$key}"] = "{$definition['label']} must be true or false.";
            }
        }

        foreach ($templates as $type => $template) {
            if (! isset(NotificationTypes::all()[$type])) {
                $errors["templates.{$type}"] = 'Unknown notification type.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($actor, $values, $templates, $definitions): void {
            $old = $this->load();

            foreach ($values as $key => $value) {
                $this->store($key, $definitions[$key]['type'] ?? null, $value, $actor);
            }

            if ($templates !== []) {
                $current = $old['notifications.templates'] ?? [];

                foreach ($templates as $type => $template) {
                    $clean = array_filter(['title' => $template['title'] ?? null, 'message' => $template['message'] ?? null], fn ($text): bool => filled($text));
                    $clean === [] ? ($current = array_diff_key($current, [$type => 1])) : ($current[$type] = $clean);
                }

                $this->store('notifications.templates', null, $current, $actor);
            }

            $this->stored = null;
            $this->auditLogger->record($actor, 'hrms.settings.updated', null, array_intersect_key($old, $values), $values);
        });
    }

    /**
     * @param  array{prefix?: string, padding?: int, next_number?: int}  $data
     */
    public function updateSequence(User $actor, string $key, array $data): void
    {
        $default = self::SEQUENCES[$key] ?? null;
        abort_if($default === null, 404);

        DB::transaction(function () use ($actor, $key, $default, $data): void {
            DB::table('hrms_number_sequences')->insertOrIgnore(['key' => $key, 'prefix' => $default['prefix'], 'next_number' => 1, 'padding' => $default['padding'], 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('hrms_number_sequences')->where('key', $key)->lockForUpdate()->first();

            if (isset($data['next_number']) && $data['next_number'] < $row->next_number) {
                throw ValidationException::withMessages(['next_number' => 'The next number cannot go backwards; that could repeat an issued number.']);
            }

            $changes = array_filter(['prefix' => $data['prefix'] ?? null, 'padding' => $data['padding'] ?? null, 'next_number' => $data['next_number'] ?? null], fn ($value): bool => $value !== null);
            DB::table('hrms_number_sequences')->where('key', $key)->update([...$changes, 'updated_at' => now()]);
            $this->auditLogger->record($actor, 'hrms.settings.sequence-updated', null, ['key' => $key, 'prefix' => $row->prefix, 'padding' => $row->padding, 'next_number' => $row->next_number], ['key' => $key, ...$changes]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        return $this->stored ??= Setting::query()->get()->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value['value'] ?? null])->all();
    }

    private function store(string $key, ?string $type, mixed $value, User $actor): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => ['value' => $type === 'integer' ? (int) $value : $value], 'updated_by' => $actor->getKey()]);
    }
}
