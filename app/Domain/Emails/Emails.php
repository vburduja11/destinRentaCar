<?php

namespace App\Domain\Emails;

use App\Domain\Documents\CalendarInvite;
use App\Domain\Documents\Documents;
use App\Enums\StaffRole;
use App\Mail\BookingEmail;
use App\Models\EmailLog;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one booking email, attaches its PDFs (the newest version, issued if needed) and keeps a copy of the
 * HTML in email_logs for the booking's "Emails" tab. A dedupe key makes an email go out once only
 * (reminders, alerts). A mail server error never stops the booking step that triggered it: it is logged as failed.
 */
final class Emails
{
    public function __construct(private readonly EmailBuilder $builder, private readonly Documents $documents, private readonly CalendarInvite $calendar) {}

    /**
     * @param  array<string, mixed>  $ctx
     * @return list<EmailLog> one per recipient (empty when skipped)
     */
    public function send(EmailKind $kind, Reservation $reservation, array $ctx = [], ?User $by = null, ?string $once = null): array
    {
        $dedupe = $once !== null ? $kind->value.':'.$reservation->id.':'.$once : null;
        if ($dedupe !== null && EmailLog::query()->where(fn ($q) => $q->where('dedupe_key', $dedupe)->orWhere('dedupe_key', 'like', $dedupe.'#%'))->exists()) {
            return [];
        }
        $email = (string) $reservation->customer?->email;
        $recipients = $kind->toStaff() ? $this->staff() : ($email !== '' ? [$email] : []);
        if ($recipients === []) {
            return [];
        }

        $message = $this->builder->build($kind, $reservation, $ctx);
        $files = $this->files($message, $reservation, $by);
        $logs = [];
        foreach ($recipients as $i => $to) {
            $mail = new BookingEmail($kind, $reservation, $message, $files);
            $log = new EmailLog([
                'reservation_id' => $reservation->id,
                'kind' => $kind,
                'to' => $to,
                'subject' => $message->subject,
                'html' => $mail->render(),
                'attachments' => array_column($files, 'name'),
                'dedupe_key' => $dedupe !== null ? $dedupe.($i > 0 ? '#'.$i : '') : null,
                'sent_by' => $by?->id,
            ]);
            try {
                Mail::to($to)->send($mail);
                $log->status = 'sent';
            } catch (Throwable $e) {
                report($e);
                $log->status = 'failed';
                $log->error = mb_substr($e->getMessage(), 0, 250);
            }
            $log->save();
            $logs[] = $log;
        }

        return $logs;
    }

    /** "The bookings team": owners and managers with an email address. */
    /** @return list<string> */
    public function staff(): array
    {
        return User::role([StaffRole::Owner->value, StaffRole::Manager->value])->whereNotNull('email')->orderBy('id')->pluck('email')->unique()->values()->all();
    }

    /** @return list<array{name: string, bytes: string, mime: string}> */
    private function files(EmailMessage $message, Reservation $reservation, ?User $by): array
    {
        $files = [];
        foreach (config('drc.email_pdfs') ? $message->documents : [] as $d) {
            // Receipts are issued fresh so the PDF matches the email; the rest reuse the newest copy.
            $doc = $this->documents->issue($d['kind'], $reservation, $d['source'], $by);
            $files[] = ['name' => $doc->fileName(), 'bytes' => $this->documents->contents($doc), 'mime' => 'application/pdf'];
        }
        if ($message->calendar) {
            $files[] = ['name' => $reservation->number.'.ics', 'bytes' => $this->calendar->for($reservation), 'mime' => 'text/calendar'];
        }

        return $files;
    }
}
