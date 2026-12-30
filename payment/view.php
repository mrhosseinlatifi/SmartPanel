<?php


# reason => [state, title, message]; show.php only accepts these codes, a free text in the URL is never printed
function payment_reasons(): array
{
    return [
        'error' => ['failed', 'لینک پرداخت ساخته نشد', 'در ساخت لینک پرداخت خطایی رخ داد. به ربات برگردید و دوباره لینک پرداخت دریافت کنید.'],
        'canceled' => ['failed', 'پرداخت ناموفق بود', 'تراکنش انجام یا تایید نشد. اگر از پرداخت منصرف شده‌اید نیازی به کار دیگری نیست. به ربات برگردید و در صورت نیاز دوباره لینک پرداخت دریافت کنید.'],
        'time' => ['failed', 'زمان پرداخت تمام شد', 'زمان مجاز برای پرداخت به پایان رسیده است. به ربات برگردید و دوباره لینک پرداخت دریافت کنید.'],
        'expired' => ['failed', '???? ?????? ????? ??? ???', '???? ?????? ???? ?????? ???? ?? ???? ???????.'],
        'off' => ['failed', 'درگاه غیرفعال است', 'این درگاه فعلاً غیرفعال است. به ربات برگردید و درگاه دیگری را انتخاب کنید.'],
        'iran_ip' => ['failed', 'فیلترشکن روشن است', 'برای پرداخت، ابتدا فیلترشکن (VPN) را خاموش کنید و دوباره از ربات لینک پرداخت را باز کنید.'],
        'gateway' => ['failed', 'لینک پرداخت معتبر نیست', 'این لینک مربوط به درگاه دیگری است یا دیگر معتبر نیست. به ربات برگردید و دوباره لینک پرداخت دریافت کنید.'],
        'duplicate' => ['failed', 'تراکنش تکراری است', 'این تراکنش قبلاً ثبت شده است. موجودی حساب خود را در ربات بررسی کنید.'],
        'card' => ['failed', 'کارت پرداخت‌کننده تایید نشد', 'پرداخت باید با کارت احراز هویت‌شده‌ی شما انجام شود. برای اطلاعات بیشتر به پشتیبانی ربات پیام دهید.'],
        'card_required' => ['failed', 'احراز کارت لازم است', 'برای ادامهٔ پرداخت به ربات برگردید و مراحل احراز کارت را انجام دهید.'],
        'phone' => ['failed', 'احراز شماره همراه لازم است', 'برای تأیید شمارهٔ همراه و دریافت لینک پرداخت به ربات برگردید.'],
        'amount' => ['failed', 'مبلغ پرداختی مطابقت ندارد', 'مبلغ پرداخت‌شده با مبلغ فاکتور یکی نیست. برای پیگیری به پشتیبانی ربات پیام دهید.'],
        'tracking' => ['failed', 'کد پیگیری معتبر نیست', 'اطلاعات بازگشتی از درگاه با فاکتور شما یکی نیست. برای پیگیری به پشتیبانی ربات پیام دهید.'],
        'invalid' => ['failed', 'درخواست نامعتبر است', 'لینک پرداخت ناقص یا نامعتبر است. به ربات برگردید و دوباره لینک پرداخت دریافت کنید.'],
        'notfound' => ['info', 'تراکنش پیدا نشد', 'تراکنشی با این کد پیگیری ثبت نشده است. موجودی حساب خود را در ربات بررسی کنید.'],
        'pending' => ['pending', 'تراکنش در دست بررسی است', 'پرداخت شما هنوز توسط درگاه تایید نهایی نشده است. چند دقیقه دیگر دوباره بررسی کنید؛ در صورت تایید، موجودی شما خودکار افزایش می‌یابد.'],
    ];
}

function payment_fail_url(string $reason = 'error'): string
{
    global $domin, $idbot;

    return 'https://' . $domin . '/payment/show.php?NOK&idbot=' . rawurlencode((string) $idbot) . '&reason=' . rawurlencode($reason);
}

function payment_fail_page(string $reason, int $http = 200)
{
    global $idbot;

    payment_view('failed', ['reason' => $reason, 'idbot' => $idbot, 'http' => $http]);
    exit;
}

# $state: success | failed | pending | info | redirect
# $o: reason, title, message, rows [label => value], links [label => URL], idbot, url (redirect), retry (bool), http
function payment_view(string $state, array $o = []): void
{
    $reasons = payment_reasons();
    if (isset($o['reason'], $reasons[$o['reason']])) {
        [$state, $title, $message] = $reasons[$o['reason']];
    } else {
        $title = $o['title'] ?? '';
        $message = $o['message'] ?? '';
    }

    $defaults = [
        'success' => ['پرداخت موفق', 'حساب کاربری شما در ربات با موفقیت شارژ شد.'],
        'failed' => ['پرداخت ناموفق', 'تراکنش انجام نشد. به ربات برگردید و دوباره لینک پرداخت دریافت کنید.'],
        'pending' => ['تراکنش در دست بررسی است', 'چند دقیقه دیگر دوباره بررسی کنید.'],
        'info' => ['اطلاعات تراکنش', ''],
        'redirect' => ['در حال انتقال به درگاه پرداخت', 'چند لحظه صبر کنید. اگر منتقل نشدید روی دکمه‌ی زیر بزنید.'],
    ];
    $title = $title !== '' ? $title : $defaults[$state][0];
    $message = $message !== '' ? $message : $defaults[$state][1];

    $idbot = isset($o['idbot']) && preg_match('/^[a-zA-Z0-9_]{1,64}$/', (string) $o['idbot']) ? (string) $o['idbot'] : '';
    $url = '';
    if ($state === 'redirect' && isset($o['url']) && preg_match('#^https?://#i', (string) $o['url'])) {
        $url = (string) $o['url'];
    }
    $rows = is_array($o['rows'] ?? null) ? $o['rows'] : [];
    $nonce = base64_encode(random_bytes(16));
    $e = function ($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    };

    if (!headers_sent()) {
        http_response_code((int) ($o['http'] ?? 200));
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: ' . ($url !== '' ? 'strict-origin' : 'no-referrer'));
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    }

    $icons = [
        'success' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
        'failed' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/></svg>',
        'pending' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>',
        'info' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 8h.01"/></svg>',
        'redirect' => '<svg viewBox="0 0 24 24" aria-hidden="true" class="spin"><path d="M12 3.5a8.5 8.5 0 1 1-8.5 8.5"/></svg>',
    ];

    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="color-scheme" content="light dark"><meta name="robots" content="noindex">'
        . '<title>' . $e($title) . ($idbot !== '' ? ' | @' . $e($idbot) : '') . '</title>';
    if ($url !== '') {
        echo '<noscript><meta http-equiv="refresh" content="0;url=' . $e($url) . '"></noscript>';
    }
    echo '<style nonce="' . $nonce . '">'
        . ':root{--bg:#f2f2f2;--card:#fff;--text:#1d1f23;--muted:#6b7280;--line:#e5e7eb;--btn:#0aa5c0;--btn-text:#fff;'
        . '--success:#1fbf3b;--failed:#f81c1c;--pending:#f59e0b;--info:#6b7280;--redirect:#0aa5c0}'
        . '@media(prefers-color-scheme:dark){:root{--bg:#15171a;--card:#1f2226;--text:#f3f4f6;--muted:#9ca3af;--line:#2f343a}}'
        . '*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}'
        . 'body{margin:0;min-height:100vh;min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:16px;'
        . 'background:var(--bg);color:var(--text);font-family:Tahoma,"Segoe UI",system-ui,-apple-system,sans-serif;line-height:1.8}'
        . '.card{width:100%;max-width:440px;background:var(--card);border-radius:20px;box-shadow:0 8px 30px rgba(0,0,0,.08);overflow:hidden}'
        . '.head{display:flex;justify-content:center;padding:28px 16px 12px}'
        . '.badge{width:64px;height:64px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;background:var(--c)}'
        . '.badge.success{--c:var(--success)}.badge.failed{--c:var(--failed)}.badge.pending{--c:var(--pending)}.badge.info{--c:var(--info)}.badge.redirect{--c:var(--redirect)}'
        . '.badge svg{width:34px;height:34px;fill:none;stroke:currentColor;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}'
        . '.spin{animation:spin 1s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}'
        . '@media(prefers-reduced-motion:reduce){.spin{animation:none}}'
        . '.body{padding:4px 24px 26px;text-align:center}'
        . 'h1{margin:8px 0 6px;font-size:1.3rem;line-height:1.5}'
        . 'p{margin:0 0 4px;color:var(--muted);font-size:.95rem;overflow-wrap:anywhere}'
        . 'dl{margin:20px 0 4px;text-align:right;border:1px solid var(--line);border-radius:12px;overflow:hidden}'
        . '.row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 14px;border-bottom:1px solid var(--line)}'
        . '.row:last-child{border-bottom:0}dt{color:var(--muted);font-size:.85rem;flex:none}'
        . 'dd{margin:0;font-weight:700;font-size:.95rem;min-width:0;text-align:left;overflow-wrap:anywhere}'
        . 'dd bdi{unicode-bidi:isolate}.code{font-family:ui-monospace,Consolas,monospace;direction:ltr;display:inline-block}'
        . '.copy{margin-inline-start:8px;border:1px solid var(--line);background:transparent;color:var(--muted);border-radius:8px;padding:2px 10px;font:inherit;font-size:.8rem;cursor:pointer}'
        . '.actions{display:flex;flex-direction:column;gap:10px;margin-top:22px}'
        . '.btn{display:block;width:100%;padding:12px 16px;border-radius:30px;background:var(--btn);color:var(--btn-text);text-decoration:none;font:inherit;font-weight:700;border:0;cursor:pointer;text-align:center}'
        . '.btn:hover,.btn:focus-visible{filter:brightness(.92)}.btn.second{background:transparent;color:var(--btn);border:1px solid var(--btn)}'
        . '.foot{padding:12px;text-align:center;font-size:.8rem;color:var(--muted);border-top:1px solid var(--line)}'
        . '@media(max-width:380px){.body{padding:4px 16px 22px}h1{font-size:1.15rem}.row{flex-direction:column;align-items:flex-start;gap:2px}dd{text-align:right}}'
        . '</style></head><body><main class="card" role="main">'
        . '<div class="head"><div class="badge ' . $e($state) . '">' . $icons[$state] . '</div></div>'
        . '<div class="body"><h1>' . $e($title) . '</h1>' . ($message !== '' ? '<p>' . $e($message) . '</p>' : '');

    if ($rows) {
        echo '<dl>';
        foreach ($rows as $label => $value) {
            $copy = $label === 'کد پیگیری';
            echo '<div class="row"><dt>' . $e($label) . '</dt><dd>'
                . ($copy ? '<span class="code" id="copy-src">' . $e($value) . '</span><button type="button" class="copy" id="copy-btn">کپی</button>' : '<bdi>' . $e($value) . '</bdi>')
                . '</dd></div>';
        }
        echo '</dl>';
    }

    echo '<div class="actions">';
    foreach ($o['links'] ?? [] as $label => $link) {
        if (preg_match('#^https://#i', $link)) {
            echo '<a class="btn" href="' . $e($link) . '">' . $e($label) . '</a>';
        }
    }
    if ($url !== '') {
        echo '<a class="btn" href="' . $e($url) . '">رفتن به درگاه پرداخت</a>';
    }
    if ($state === 'pending' || !empty($o['retry'])) {
        echo '<button type="button" class="btn" id="retry-btn">بررسی دوباره</button>';
    }
    if ($idbot !== '' && $state !== 'redirect') {
        echo '<a class="btn' . ($state === 'pending' ? ' second' : '') . '" href="https://t.me/' . $e($idbot) . '">بازگشت به ربات</a>';
    }
    echo '</div></div>';
    if ($idbot !== '') {
        echo '<div class="foot">@' . $e($idbot) . '</div>';
    }
    echo '</main><script nonce="' . $nonce . '">'
        . 'var c=document.getElementById("copy-btn"),s=document.getElementById("copy-src");'
        . 'if(c&&s){c.addEventListener("click",function(){var t=s.textContent;'
        . 'function done(){c.textContent="کپی شد";setTimeout(function(){c.textContent="کپی"},1500)}'
        . 'if(navigator.clipboard){navigator.clipboard.writeText(t).then(done,function(){})}'
        . 'else{var r=document.createRange();r.selectNode(s);var g=getSelection();g.removeAllRanges();g.addRange(r);try{document.execCommand("copy");done()}catch(x){}}})}'
        . 'var r=document.getElementById("retry-btn");if(r){r.addEventListener("click",function(){location.reload()})}';
    if ($url !== '') {
        echo 'window.location.href=' . json_encode($url, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) . ';';
    }
    echo '</script></body></html>';
}
