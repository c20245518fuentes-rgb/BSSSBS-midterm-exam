<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentNotification extends Notification
{
    public function __construct(
        public Appointment $appointment,
        public string $event,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->event === 'reminder' ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appointment = $this->appointment->loadMissing(['stylist', 'service']);

        return (new MailMessage)
            ->subject('Appointment reminder')
            ->greeting('Hello '.$notifiable->name)
            ->line('This is a reminder for your appointment on '.$appointment->appointment_datetime->format('M j, Y \a\t g:i A').'.')
            ->line($appointment->service->name.' with '.$appointment->stylist->name.'.')
            ->action('View appointments', route('appointments.index'));
    }

    /**
     * @return array{event: string, title: string, message: string, url: string, appointment_id: int}
     */
    public function toDatabase(object $notifiable): array
    {
        $appointment = $this->appointment->loadMissing(['client', 'stylist', 'service']);
        $appointmentTime = $appointment->appointment_datetime->format('M j, Y \a\t g:i A');
        [$title, $message] = match ($this->event) {
            'booked' => ['Appointment booked', 'Your appointment on '.$appointmentTime.' has been booked.'],
            'rescheduled' => ['Appointment rescheduled', 'Your appointment has been rescheduled to '.$appointmentTime.'.'],
            'cancelled' => ['Appointment cancelled', 'Your appointment on '.$appointmentTime.' was cancelled.'],
            'paid' => ['Payment received', 'Your appointment on '.$appointmentTime.' has been marked as paid.'],
            'new_booking' => [
                'New customer booking',
                $appointment->client->name.' booked '.$appointment->service->name.' with '.$appointment->stylist->name.' on '.$appointmentTime.'.',
            ],
            'customer_cancelled' => [
                'Customer cancelled an appointment',
                $appointment->client->name.' cancelled an appointment with '.$appointment->stylist->name.' on '.$appointmentTime.'.',
            ],
            default => ['Appointment reminder', 'Your appointment is scheduled for '.$appointmentTime.'.'],
        };

        return [
            'event' => $this->event,
            'title' => $title,
            'message' => $message,
            'url' => route('appointments.index'),
            'appointment_id' => $appointment->id,
        ];
    }
}
