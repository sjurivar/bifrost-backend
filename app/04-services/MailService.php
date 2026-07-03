<?php

declare(strict_types=1);

namespace App\Service;

final class MailService
{
    /** @param array<string, string> $vars */
    public function sendTemplate(string $to, string $template, array $vars = []): bool
    {
        $to = trim($to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $subject = $this->subjectForTemplate($template, $vars);
        $body = $this->bodyForTemplate($template, $vars);
        $driver = strtolower(trim((string) ($_ENV['MAIL_DRIVER'] ?? 'log')));

        if ($driver === 'log') {
            error_log(sprintf('[mail] to=%s template=%s subject=%s', $to, $template, $subject));

            return true;
        }

        $from = trim((string) ($_ENV['MAIL_FROM'] ?? 'noreply@bifrost.local'));
        $fromName = trim((string) ($_ENV['MAIL_FROM_NAME'] ?? 'Bifrost'));
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/plain; charset=utf-8',
            'From: ' . $this->formatAddress($from, $fromName),
        ];

        return @mail($to, $subject, $body, implode("\r\n", $headers));
    }

    /** @param array<string, string> $vars */
    private function subjectForTemplate(string $template, array $vars): string
    {
        return match ($template) {
            'organizer_application_pending' => 'Ny arrangørsøknad: ' . ($vars['organization_name'] ?? ''),
            'organizer_approved' => 'Arrangørsøknad godkjent',
            'organizer_rejected' => 'Arrangørsøknad avslått',
            'member_invited' => 'Invitasjon til ' . ($vars['organization_name'] ?? 'arrangør'),
            'member_added' => 'Du er lagt til som medlem',
            'invitation_accepted' => 'Medlemsinvitasjon akseptert',
            default => 'Melding fra Bifrost',
        };
    }

    /** @param array<string, string> $vars */
    private function bodyForTemplate(string $template, array $vars): string
    {
        return match ($template) {
            'organizer_application_pending' => sprintf(
                "Ny arrangørsøknad i %s\n\nArrangør: %s\nSøker: %s\n\nGodkjenn i admin: %s\n",
                $vars['tenant_name'] ?? '',
                $vars['organization_name'] ?? '',
                $vars['requester_name'] ?? '',
                $vars['admin_url'] ?? '',
            ),
            'organizer_approved' => sprintf(
                "Hei %s,\n\nDin søknad om å bli arrangør for \"%s\" er godkjent for sesongen %s.\n\nLogg inn i arrangørportalen: %s\n",
                $vars['requester_name'] ?? '',
                $vars['organization_name'] ?? '',
                $vars['season_name'] ?? '',
                $vars['portal_url'] ?? '',
            ),
            'organizer_rejected' => sprintf(
                "Hei %s,\n\nDin søknad om å bli arrangør for \"%s\" er dessverre avslått.\n\nBegrunnelse: %s\n",
                $vars['requester_name'] ?? '',
                $vars['organization_name'] ?? '',
                $vars['rejection_reason'] ?? 'Ikke oppgitt',
            ),
            'member_invited' => sprintf(
                "Du er invitert til å bli medlem av \"%s\" som %s.\n\nAksepter invitasjonen: %s\n\nHar du ikke Bifrost-konto, registrer deg først på %s\n",
                $vars['organization_name'] ?? '',
                $vars['role'] ?? '',
                $vars['invite_url'] ?? '',
                $vars['register_url'] ?? '',
            ),
            'member_added' => sprintf(
                "Du er lagt til i \"%s\" med rollen %s.\n\nÅpne arrangørportalen: %s\n",
                $vars['organization_name'] ?? '',
                $vars['role'] ?? '',
                $vars['portal_url'] ?? '',
            ),
            'invitation_accepted' => sprintf(
                "%s har akseptert invitasjonen til \"%s\".\n",
                $vars['member_name'] ?? '',
                $vars['organization_name'] ?? '',
            ),
            default => $vars['body'] ?? 'Melding fra Bifrost',
        };
    }

    private function formatAddress(string $email, string $name): string
    {
        if ($name === '') {
            return $email;
        }

        return sprintf('%s <%s>', $name, $email);
    }
}
