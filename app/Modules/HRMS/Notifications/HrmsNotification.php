<?php

namespace App\Modules\HRMS\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A rendered HRMS notification, delivered in-app and, when enabled and the user has an email address, by email.
 */
class HrmsNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(private string $type, private string $title, private string $message, private bool $email, private array $context = []) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->email && filled($notifiable->email) ? ['database', 'mail'] : ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'hrms.'.$this->type, 'title' => $this->title, 'message' => $this->message, ...$this->context];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title)->greeting('Hello '.$notifiable->name.',')->line($this->message);
    }
}
