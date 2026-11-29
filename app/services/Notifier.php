<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Emails a summary when a screening completes.
 *
 * Recipients: the case owner's login email, plus any addresses in notify.emails.
 * Sending: SMTP when notify.smtp.host is set (recommended on SiteGround: use a
 * mailbox on the domain, host mail.<domain>, port 465, ssl), otherwise PHP mail().
 */
final class Notifier
{
    public static function enabled(): bool
    {
        return (bool) config('notify.enabled', true);
    }

    public static function screeningComplete(int $caseId): void
    {
        if (!self::enabled()) {
            return;
        }
        try {
            $case = row('SELECT c.*, u.email AS owner_email, u.name AS owner_name FROM cases c LEFT JOIN users u ON u.id = c.owner_id WHERE c.id = ?', [$caseId]);
            if (!$case) {
                return;
            }
            $to = array_values(array_unique(array_filter(array_map('trim', array_merge(
                [(string) ($case['owner_email'] ?? '')],
                (array) config('notify.emails', [])
            )), fn($a) => filter_var($a, FILTER_VALIDATE_EMAIL))));
            if (!$to) {
                return;
            }
            [$subject, $html, $text] = self::compose($case);
            self::send($to, $subject, $html, $text);
            app_log("case $caseId completion email sent to " . implode(', ', $to));
        } catch (Throwable $e) {
            // Never let a mail problem break a screening.
            app_log("case $caseId completion email failed: " . $e->getMessage());
        }
    }

    /** @return array{0:string,1:string,2:string} */
    private static function compose(array $case): array
    {
        $score = $case['trust_score'] !== null ? (int) $case['trust_score'] : null;
        $band = risk_band($score);
        $flags = json_decode((string) $case['red_flags'], true) ?: [];
        $cs = json_decode((string) $case['category_scores'], true) ?: [];
        $cov = !empty($cs['checklist']) ? Checklist::coverage($cs['checklist']) : null;
        $link = rtrim((string) config('app_url', 'https://diligence.thinkotb.eu'), '/') . '/index.php?p=case&id=' . (int) $case['id'];
        $scoreTxt = $score === null ? 'no score' : "$score%";

        $subject = sprintf('Screening complete: %s · %s (%s)', $case['name'], $scoreTxt, $band['label']);

        $flagLines = [];
        foreach (array_slice($flags, 0, 6) as $f) {
            $flagLines[] = strtoupper($f['severity']) . ': ' . $f['title'];
        }
        $covTxt = $cov ? sprintf('%d of %d checks covered: %d clear, %d concern, %d adverse, %d no information.',
            $cov['done'], $cov['total'], $cov['clear'], $cov['concern'], $cov['adverse'], $cov['not_found']) : '';

        $text = "Screening complete for {$case['name']} ({$case['ref']}).\n\n"
            . "Trust Score: $scoreTxt, {$band['label']}\n"
            . ($covTxt ? "Checklist: $covTxt\n" : '')
            . 'Red flags: ' . ($flagLines ? "\n- " . implode("\n- ", $flagLines) : 'none') . "\n\n"
            . trim((string) $case['summary']) . "\n\n"
            . ($case['screen_error'] ? "Notes: {$case['screen_error']}\n\n" : '')
            . "Open the case: $link\n";

        $colour = ['low' => '#2e7d4f', 'moderate' => '#3c6e9c', 'elevated' => '#b7791f', 'high' => '#C0392B'][$band['key']] ?? '#555555';
        $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $flagHtml = '';
        foreach (array_slice($flags, 0, 6) as $f) {
            $sev = $f['severity'] === 'critical' || $f['severity'] === 'high' ? '#C0392B' : '#555555';
            $flagHtml .= '<li style="margin:4px 0"><b style="color:' . $sev . '">' . $h(strtoupper($f['severity'])) . '</b> ' . $h($f['title']) . '</li>';
        }
        $html = '<div style="font-family:Arial,sans-serif;color:#1A1A2E;max-width:560px">'
            . '<div style="border-top:5px solid #C0392B;padding:18px 0 6px"><b style="font-size:13px;letter-spacing:.08em;color:#555">THINKOTB DILIGENCE</b></div>'
            . '<h2 style="margin:6px 0 2px">Screening complete</h2>'
            . '<p style="margin:0 0 16px;color:#555">' . $h($case['name']) . ' · ' . $h($case['ref']) . '</p>'
            . '<table style="border-collapse:collapse;margin-bottom:14px"><tr>'
            . '<td style="font-size:40px;font-weight:900;color:' . $colour . ';padding-right:16px">' . $h($scoreTxt) . '</td>'
            . '<td style="color:' . $colour . ';font-weight:700">' . $h($band['label']) . '<br><span style="color:#555;font-weight:400;font-size:13px">Trust Score</span></td>'
            . '</tr></table>'
            . ($covTxt ? '<p style="font-size:14px;color:#555">' . $h($covTxt) . '</p>' : '')
            . '<p style="font-size:14px;line-height:1.5">' . nl2br($h(trim((string) $case['summary']))) . '</p>'
            . ($flagHtml ? '<p style="margin:14px 0 4px"><b>Red flags</b></p><ul style="padding-left:18px;margin:0;font-size:14px">' . $flagHtml . '</ul>' : '<p style="font-size:14px"><b>Red flags:</b> none</p>')
            . ($case['screen_error'] ? '<p style="font-size:13px;color:#8a5a12">' . nl2br($h($case['screen_error'])) . '</p>' : '')
            . '<p style="margin:22px 0"><a href="' . $h($link) . '" style="background:#C0392B;color:#fff;text-decoration:none;padding:11px 20px;border-radius:6px;font-weight:700">Open the case</a></p>'
            . '<p style="font-size:11px;color:#999;border-top:1px solid #EBEBEB;padding-top:10px">Confidential. Automated message from ThinkOTB Diligence.</p>'
            . '</div>';
        return [$subject, $html, $text];
    }

    /** @param string[] $to */
    public static function send(array $to, string $subject, string $html, string $text): void
    {
        $m = new PHPMailer(true);
        $m->CharSet = 'UTF-8';
        $smtp = (array) config('notify.smtp', []);
        if (!empty($smtp['host'])) {
            $m->isSMTP();
            $m->Host = (string) $smtp['host'];
            $m->Port = (int) ($smtp['port'] ?? 465);
            $secure = $smtp['secure'] ?? 'ssl';
            $m->SMTPSecure = match ($secure) { 'tls' => PHPMailer::ENCRYPTION_STARTTLS, 'none' => '', default => PHPMailer::ENCRYPTION_SMTPS };
            $m->SMTPAutoTLS = $secure !== 'none';
            $m->SMTPAuth = !empty($smtp['user']);
            $m->Username = (string) ($smtp['user'] ?? '');
            $m->Password = (string) ($smtp['pass'] ?? '');
            $m->Timeout = 15;
        }
        $from = (string) config('notify.from', $smtp['user'] ?? 'noreply@diligence.thinkotb.eu');
        $m->setFrom($from, 'ThinkOTB Diligence');
        foreach ($to as $addr) {
            $m->addAddress($addr);
        }
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body = $html;
        $m->AltBody = $text;
        $m->send();
    }
}
