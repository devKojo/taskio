<?php

namespace App\Mail;

use App\Models\ClassGroup;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StudentEnrolled extends Mailable
{
    use Queueable, SerializesModels;

    public User $user;
    public ClassGroup $classGroup;

    /**
     * Create a new message instance.
     */
    public function __construct(User $user, ClassGroup $classGroup)
    {
        $this->user = $user;
        $this->classGroup = $classGroup;
    }
    public function build(): StudentEnrolled
    {
        return $this->subject('You were enrolled in a class')
            ->view('emails.enrolled')
            ->with([
                'user' => $this->user,
                'classGroup' => $this->classGroup,
                'instructor' => User::find($this->classGroup->created_by),
            ]);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Student Enrolled',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.enrolled',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
