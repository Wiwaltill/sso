<?php
declare(strict_types=1);
namespace ProductionPortal;
use PDO;

/** Build matching HTML and plain-text content. All supplied content is text, never markup. */
function portalEmail(PDO $db, string $title, string $greeting, array $paragraphs, array $details = [], string $button = '', string $url = '', string $footer = ''): array
{
    $settings = portalSettings($db);
    $design = $settings['design'];
    $company = $design['company_name'] ?: 'Produktionsportal';
    $primary = preg_match('/\A#[0-9a-f]{6}\z/i', $design['primary_color']) ? $design['primary_color'] : '#0d6efd';
    $header = preg_match('/\A#[0-9a-f]{6}\z/i', $design['header_color']) ? $design['header_color'] : '#0d6efd';
    $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $logo = null;
    if ($settings['has_logo']) {
        $row = $db->query('SELECT logo, logo_type FROM portal_design WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if ($row && is_string($row['logo']) && in_array($row['logo_type'], ['image/png','image/jpeg','image/webp'], true)) $logo = $row;
    }
    $content = '<h1 style="margin:0 0 24px;font-size:26px;line-height:1.25">'.$escape($title).'</h1><p>'.$escape($greeting).'</p>';
    foreach ($paragraphs as $paragraph) $content .= '<p style="margin:0 0 18px">'.nl2br($escape($paragraph)).'</p>';
    $plain = $company."\n\n".$title."\n\n".$greeting."\n\n".implode("\n\n", $paragraphs);
    if ($details) {
        $content .= '<table role="presentation" width="100%" cellpadding="10" cellspacing="0" style="background:#f3f6fb;border-radius:10px;margin:22px 0">';
        foreach ($details as $label => $value) {
            $content .= '<tr><td style="vertical-align:top;font-weight:700">'.$escape($label).'</td><td style="overflow-wrap:anywhere">'.$escape($value).'</td></tr>';
            $plain .= "\n".$label.': '.$value;
        }
        $content .= '</table>';
    }
    if ($url !== '') {
        $url = httpsUrl($url);
        $content .= '<p style="margin:26px 0"><a href="'.$escape($url).'" style="display:inline-block;background:'.$primary.';color:'.brandInk($primary).';text-decoration:none;padding:14px 22px;border-radius:9px;font-weight:700">'.$escape($button).'</a></p>';
        $content .= '<p style="font-size:13px;color:#6c7585">Falls der Button nicht funktioniert, kopiere diesen Link in deinen Browser:<br><a style="color:#495057;word-break:break-all" href="'.$escape($url).'">'.$escape($url).'</a></p>';
        $plain .= "\n\n".$button.":\n".$url;
    }
    if ($footer !== '') {
        $content .= '<p style="margin:24px 0 0;font-size:14px;color:#6c7585">'.nl2br($escape($footer)).'</p>';
        $plain .= "\n\n".$footer;
    }
    $html = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$escape($title).'</title></head><body style="margin:0;background:#f3f6fb;font-family:Arial,sans-serif;color:#172033"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="padding:32px 16px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e5e9f0"><tr><td style="background:'.$header.';color:'.brandInk($header).';padding:22px 28px;font-size:22px;font-weight:700">'.($logo ? '<img src="cid:portal-logo" alt="" style="display:block;max-width:180px;max-height:56px;margin-bottom:12px">' : '').$escape($company).'</td></tr><tr><td style="padding:28px;font-size:16px;line-height:1.55">'.$content.'</td></tr><tr><td style="padding:0 28px 24px;color:#6c7585;font-size:12px">Automatische Nachricht aus deinem Produktionsportal · '.$escape($company).'</td></tr></table></td></tr></table></body></html>';
    return ['html'=>$html,'text'=>$plain,'logo'=>$logo];
}
