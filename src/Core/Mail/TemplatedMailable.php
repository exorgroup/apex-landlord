<?php

namespace Apex\Landlord\Core\Mail;

use Apex\Landlord\Core\Mail\EmailStyles;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

// Generic mailable for branded system emails (App\Support\TemplatedMail). Carries an
// already-rendered subject + HTML body (placeholders substituted, values escaped) plus
// the per-email chrome (profile), optional facts table and CTA, rendered through the
// shared email-safe shell (resources/views/emails/shell.blade.php).
class TemplatedMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $bodyHtml,
        public array $profile = [],
        public array $facts = [],
        public ?array $cta = null,
        public string $preheader = '',
    ) {}

    public function build(): self
    {
        $p = $this->profile ?: EmailStyles::default();

        return $this->subject($this->subjectLine)->view('landlord::emails.shell', [
            'accent' => $p['accent'],
            'accentSoft' => $p['accentSoft'],
            'badge' => $p['badge'],
            'heading' => $p['heading'],
            'iconSvg' => EmailStyles::iconSvg($p['icon'], $p['accent']),
            'bodyHtml' => $this->bodyHtml,
            'facts' => $this->facts,
            'cta' => $this->cta,
            'preheader' => $this->preheader !== '' ? $this->preheader : $this->subjectLine,
        ]);
    }
}
