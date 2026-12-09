<?php

namespace App\Modules\HRMS\Support;

/**
 * Notification kinds with their default wording. HR can override the title and message in settings;
 * {placeholders} are replaced from the values the sender provides.
 */
class NotificationTypes
{
    /**
     * @return array<string, array{label: string, title: string, message: string, placeholders: list<string>}>
     */
    public static function all(): array
    {
        return [
            'leave.applied' => ['label' => 'Leave application submitted', 'title' => 'Leave request from {employee}', 'message' => '{employee} applied for {days} day(s) of {leave_type} from {from} to {to}.', 'placeholders' => ['employee', 'leave_type', 'days', 'from', 'to']],
            'leave.decided' => ['label' => 'Leave decision', 'title' => 'Your leave was {status}', 'message' => 'Your {leave_type} leave from {from} to {to} was {status}.', 'placeholders' => ['leave_type', 'from', 'to', 'status']],
            'attendance-correction.requested' => ['label' => 'Attendance correction requested', 'title' => 'Attendance correction from {employee}', 'message' => '{employee} asked to correct attendance for {date}.', 'placeholders' => ['employee', 'date']],
            'attendance-correction.decided' => ['label' => 'Attendance correction decision', 'title' => 'Attendance correction {status}', 'message' => 'Your attendance correction for {date} was {status}.', 'placeholders' => ['date', 'status']],
            'birthday.today' => ['label' => 'Birthday', 'title' => 'Happy birthday, {employee}!', 'message' => 'Wishing you a wonderful birthday from everyone at {company}.', 'placeholders' => ['employee', 'company']],
            'birthday.team' => ['label' => 'Team birthday reminder', 'title' => 'Birthday today: {employee}', 'message' => '{employee} in your team celebrates a birthday today.', 'placeholders' => ['employee']],
            'anniversary.today' => ['label' => 'Work anniversary', 'title' => 'Congratulations on {years} year(s), {employee}!', 'message' => 'Today marks {years} year(s) with {company}. Thank you for your contribution.', 'placeholders' => ['employee', 'years', 'company']],
            'anniversary.team' => ['label' => 'Team anniversary reminder', 'title' => 'Work anniversary: {employee}', 'message' => '{employee} in your team completes {years} year(s) today.', 'placeholders' => ['employee', 'years']],
            'document.expiring' => ['label' => 'Document expiry', 'title' => 'Document expiry reminder', 'message' => '{document} of {employee} {state} on {expiry}.', 'placeholders' => ['document', 'employee', 'state', 'expiry']],
            'interview.scheduled' => ['label' => 'Interview scheduled', 'title' => 'Interview scheduled with {candidate}', 'message' => 'Round {round} with {candidate} is scheduled for {when}.', 'placeholders' => ['candidate', 'round', 'when']],
            'onboarding.started' => ['label' => 'Onboarding started', 'title' => 'Welcome! Your onboarding has started', 'message' => 'Your onboarding checklist is ready; HR will guide you through each task.', 'placeholders' => ['employee']],
            'onboarding.team' => ['label' => 'New joiner onboarding', 'title' => 'Onboarding started for {employee}', 'message' => '{employee} is joining your team. Onboarding tasks have been created.', 'placeholders' => ['employee']],
            'payroll.processed' => ['label' => 'Payroll processed', 'title' => 'Your payslip for {period} is ready', 'message' => 'Payroll for {period} has been processed. You can download your payslip now.', 'placeholders' => ['period']],
            'separation.submitted' => ['label' => 'Resignation submitted', 'title' => 'Separation request from {employee}', 'message' => '{employee} submitted a {type} with last working day {last_day}.', 'placeholders' => ['employee', 'type', 'last_day']],
            'separation.decided' => ['label' => 'Resignation decision', 'title' => 'Your separation request was {status}', 'message' => 'Your {type} request was {status}. Last working day: {last_day}.', 'placeholders' => ['type', 'status', 'last_day']],
        ];
    }
}
