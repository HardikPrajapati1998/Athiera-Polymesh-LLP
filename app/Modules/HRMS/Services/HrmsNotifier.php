<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Employee;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Notifications\HrmsNotification;
use App\Modules\HRMS\Support\EmployeeAccess;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Sends HRMS notifications using the wording from settings. Delivery problems are reported but never break the business action.
 */
class HrmsNotifier
{
    public function __construct(private SettingsService $settings, private EmployeeAccess $access) {}

    /**
     * @param  iterable<User|null>  $recipients
     * @param  array<string, scalar|null>  $values
     * @param  array<string, mixed>  $context
     */
    public function send(iterable $recipients, string $type, array $values = [], array $context = [], ?User $except = null): int
    {
        $template = $this->settings->template($type);
        $replacements = [];

        foreach ($values as $name => $value) {
            $replacements['{'.$name.'}'] = (string) $value;
        }

        $title = strtr($template['title'], $replacements);
        $message = strtr($template['message'], $replacements);
        $email = $this->settings->bool('notifications.email_enabled');
        $sent = 0;

        foreach (collect($recipients)->filter()->unique(fn (User $user) => $user->getKey()) as $user) {
            if ($except !== null && $user->is($except)) {
                continue;
            }

            try {
                $user->notify(new HrmsNotification($type, $title, $message, $email, $context));
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sent;
    }

    /**
     * The login of an employee, as a recipient list.
     *
     * @return list<User>
     */
    public function employee(Employee $employee): array
    {
        return $employee->user === null ? [] : [$employee->user];
    }

    /**
     * Managers of the employee plus HR users whose scope covers them and who hold the permission.
     *
     * @return Collection<int, User>
     */
    public function approvers(Employee $employee, string $permission): Collection
    {
        $managers = Employee::query()->with('user')->whereIn('id', array_filter([$employee->reporting_manager_id, $employee->secondary_manager_id]))->get()->pluck('user')->filter();
        $hr = User::query()->whereIn('id', UserScope::query()->select('user_id'))->get()->filter(fn (User $user): bool => $user->hasPermissionTo($permission) && $this->access->inHrScope($user, $employee));

        return $managers->filter(fn (User $user): bool => $user->hasPermissionTo($permission))->concat($hr)->unique(fn (User $user) => $user->getKey())->values();
    }
}
