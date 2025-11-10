<?php

namespace App\Mail;

use App\Models\AssignmentDocument;
use App\Models\ClassGroup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class AssignmentPublished extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public AssignmentDocument $document;
    public ?ClassGroup $class;

    /**
     * Create a new message instance.
     */
    public function __construct(AssignmentDocument $document, ?ClassGroup $class = null)
    {
        $this->document = $document;
        $this->class = $class;

        // Optional: choose queue name / attempts here:
        // $this->onQueue('emails');
        // $this->tries = 3;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        $subject = "New assignment published: " . ($this->document->title ?? 'Assignment');

        $mail = $this->subject($subject)
            ->view('emails.assignments.published')
            ->with([
                'document' => $this->document,
                'class' => $this->class,
            ]);

        // Attach file from storage (if you want attachments).
        // Prefer using a download link in the email for large files. If you still
        // want to attach and the file is on your configured disk:
        // if ($this->document->key) {
        //     // e.g. attach from s3 using disk (Laravel >= 7: attachFromStorageDisk)
        //     $mail->attachFromStorageDisk('s3', $this->document->key, $this->document->title ?? 'assignment-file');
        // }

        return $mail;
    }
}
