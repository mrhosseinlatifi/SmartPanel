<?php

trait main_admin_text
{
    public function atext($tx, $data = null)
    {
        global $idbot, $key_admin;
        $t = 'انتخاب کنید ❌';
        switch ($tx) {
            case 'text':
                $t = $data;
                break;
            case 'start_panel':
                $t = "👋 به مدیریت خوش آمدید! اینجا می‌توانید تنظیمات و آمار ربات خود را مدیریت کنید.";
                break;
            case 'stats':
                $number_user = $data[0];
                $number_order = $data[1];
                $users_balance = $data[2];
                $usd_rate = $data[3];
                $date = jdate('Y/m/d - H:i:s');
                $t = "<h3>📊 آمار ربات</h3>
<table bordered striped>
<tr><td align=\"right\">👥 تعداد کاربران</td><td align=\"right\"><b>$number_user</b></td></tr>
<tr><td align=\"right\">💰 موجودی کاربران</td><td align=\"right\"><b>$users_balance</b></td></tr>
<tr><td align=\"right\">📝 سفارشات ثبت‌شده</td><td align=\"right\"><b>$number_order</b></td></tr>
<tr><td align=\"right\">💲 نرخ دلار</td><td align=\"right\"><b>$usd_rate</b> تومان</td></tr>
</table>
<hr/>
<p>برای آمار کامل روی «آمار کلی 📊» بزنید و برای دیدن دسترسی‌ها /access را بفرستید.</p>
<footer>📅 $date</footer>";
                break;
            case 'more_stats':
                $number_user = $data[0];
                $today_member = $data[1];
                $yesterdate_member = $data[2];
                $number_user_block = $data[3];
                $number_order = $data[4];
                $order_cheack_api = $data[5];
                $order_cheack_no_api = $data[6];
                $number_payment = $data[7];
                $number_payment_creted = $data[8];
                $users_balance = $data[9];
                $users_gift_balance = $data[10];
                $amount_paid = $data[11];
                $usd_rate = $data[12];
                $usd_mode_label = $data[13] === 'auto' ? '🤖 خودکار' : '✍️ دستی';
                $version = $data[14];
                $date = jdate('Y/m/d - H:i:s');
                $t = "<h3>📊 آمار کامل ربات</h3>

<h4>👥 کاربران</h4>
<table bordered striped compact>
<tr><td align=\"right\">کل کاربران</td><td align=\"right\"><b>$number_user</b></td></tr>
<tr><td align=\"right\">📈 عضو امروز</td><td align=\"right\">$today_member</td></tr>
<tr><td align=\"right\">📉 عضو دیروز</td><td align=\"right\">$yesterdate_member</td></tr>
<tr><td align=\"right\">🚫 بلاک‌شده</td><td align=\"right\">$number_user_block</td></tr>
</table>

<h4>📝 سفارشات</h4>
<table bordered striped compact>
<tr><td align=\"right\">کل سفارشات</td><td align=\"right\"><b>$number_order</b></td></tr>
<tr><td align=\"right\">🔍 در بررسی وب‌سرویس</td><td align=\"right\">$order_cheack_api</td></tr>
<tr><td align=\"right\">🔍 در بررسی دستی</td><td align=\"right\">$order_cheack_no_api</td></tr>
</table>

<h4>💳 مالی</h4>
<table bordered striped compact>
<tr><td align=\"right\">💰 موجودی کاربران</td><td align=\"right\"><b>$users_balance</b></td></tr>
<tr><td align=\"right\">🎁 هدیه استفاده‌نشده</td><td align=\"right\">$users_gift_balance</td></tr>
<tr><td align=\"right\">فاکتور ساخته‌شده</td><td align=\"right\">$number_payment_creted</td></tr>
<tr><td align=\"right\">فاکتور پرداخت‌شده</td><td align=\"right\">$number_payment</td></tr>
<tr><td align=\"right\">💵 مبلغ کل پرداختی</td><td align=\"right\"><b>$amount_paid</b></td></tr>
</table>

<h4>⚙️ سیستم</h4>
<table bordered compact>
<tr><td align=\"right\">💲 نرخ دلار</td><td align=\"right\">$usd_rate تومان ($usd_mode_label)</td></tr>
<tr><td align=\"right\">🔄 ورژن ربات</td><td align=\"right\"><code>$version</code></td></tr>
</table>

<footer>📅 تاریخ مشاهده: $date</footer>";
                break;
            case 'report':
                [$rep, $b] = $data;
                $from_day = jdate('Y/m/d', $b['from']);
                $to_day = jdate('Y/m/d', $b['to'] - 1);
                $range = $from_day === $to_day ? $from_day : "{$from_day} تا {$to_day}";
                $r = function ($label, $value) {
                    return "<tr><td align=\"right\">{$label}</td><td align=\"right\">{$value}</td></tr>\n";
                };
                $labels = [
                    'completed' => '✅ تکمیل‌شده',
                    'partial' => '⚠️ ناقص',
                    'in progress' => '🔄 در حال انجام',
                    'queued' => '⏳ در صف یا منتظر تأیید',
                ];
                $t = "<h3>💹 گزارش سود و هزینه‌ها — {$b['label']}</h3><p>{$range}</p>";
                $unknown = 0;
                $partial_estimated = 0;
                $partial_missing = 0;
                $groups = $rep['currencies'];
                $has_any_orders = array_sum(array_column($groups['irt']['by_status'], 'orders'))
                    + array_sum(array_column($groups['usd']['by_status'], 'orders')) > 0;
                foreach ($groups as $currency => $group) {
                    $status_counts = array_sum(array_column($group['by_status'], 'orders'));
                    if ($status_counts === 0 && ($has_any_orders || $currency === 'usd')) {
                        continue;
                    }
                    $unit = $currency === 'usd' ? 'دلار' : 'تومان';
                    $decimals = $currency === 'usd' ? max(4, (int) get_option('number_float', 0)) : null;
                    $fmt = fn($amount) => nformat($amount, $decimals);

                    $profit = $group['known_revenue'] - $group['cost'];
                    $margin = $group['known_revenue'] > 0 ? round($profit / $group['known_revenue'] * 100, 1) : 0;
                    $priced_orders = $group['orders'] - $group['partial_missing'];
                    $has_cost = $group['orders'] === 0 || $priced_orders > $group['unknown'];
                    $t .= "\n<h4>سفارش‌های {$unit}ی</h4><table bordered striped compact>"
                        . $r('📝 سفارش‌های بسته', '<b>' . nformat($group['orders'], 0) . '</b>')
                        . $r('💰 فروش خالص سفارش‌های بسته', '<b>' . $fmt($group['revenue']) . "</b> {$unit}")
                        . $r('🏷 هزینهٔ خرید سفارش‌های بسته', $has_cost ? $fmt($group['cost']) . " {$unit}" : '—')
                        . $r('📈 سود ناخالص سفارش‌های بسته', $has_cost ? '<b>' . $fmt($profit) . "</b> {$unit} ({$margin}٪)" : '—')
                        . $r('میانگین فروش هر سفارش', $priced_orders > 0 ? $fmt($group['revenue'] / $priced_orders) . " {$unit}" : '—')
                        . "</table>\n<table bordered striped compact>"
                        . "<tr><td align=\"right\"><b>وضعیت ({$unit})</b></td><td align=\"right\"><b>تعداد</b></td><td align=\"right\"><b>فروش</b></td><td align=\"right\"><b>هزینهٔ خرید</b></td><td align=\"right\"><b>سود ناخالص</b></td></tr>\n";
                    foreach ($group['by_status'] as $status => $metrics) {
                        $missing = $status === 'partial' ? $group['partial_missing'] : 0;
                        $has_cost = $metrics['orders'] === 0 || $metrics['orders'] > $metrics['unknown'] + $missing;
                        $cost = $has_cost ? $fmt($metrics['cost']) : '—';
                        $gross = $has_cost ? $fmt($metrics['known_revenue'] - $metrics['cost']) : '—';
                        $sales = $missing > 0 && $metrics['orders'] === $missing ? '—' : $fmt($metrics['revenue']);
                        $t .= "<tr><td align=\"right\">{$labels[$status]}</td><td align=\"right\">" . nformat($metrics['orders'], 0) . "</td><td align=\"right\">{$sales}</td><td align=\"right\">{$cost}</td><td align=\"right\">{$gross}</td></tr>\n";
                    }
                    $t .= '</table>';
                    $unknown += array_sum(array_column($group['by_status'], 'unknown'));
                    $partial_estimated += $group['partial_estimated'];
                    $partial_missing += $group['partial_missing'];

                    if ($group['products']) {
                        $t .= "\n<h4>🏆 پرسودترین محصولات ({$unit})</h4><table bordered striped compact>
<tr><td align=\"right\"><b>محصول</b></td><td align=\"right\"><b>سفارش</b></td><td align=\"right\"><b>فروش</b></td><td align=\"right\"><b>سود</b></td></tr>\n";
                        foreach ($group['products'] as $p) {
                            $t .= '<tr><td align="right">' . escapeHtml((string) $p['name']) . '</td><td align="right">' . nformat($p['orders'], 0)
                                . '</td><td align="right">' . $fmt($p['revenue']) . '</td><td align="right">' . $fmt($p['profit']) . "</td></tr>\n";
                        }
                        $t .= '</table>';
                    }
                }
                $t .= "\n<p>مبالغ دلاری با نرخ همان فاکتور محاسبه شده‌اند. مبالغ سفارش‌های در حال انجام و در صف برآورد کل سفارش‌اند. برای سفارش ناقص، فروش پس از کسر برگشت وجه و هزینه به نسبت مقدار انجام‌شده محاسبه می‌شود.</p>";
                if ($rep['legacy_currency'] > 0) {
                    $t .= "\n<p>ℹ️ " . nformat($rep['legacy_currency'], 0) . " سفارش قدیمی با مبالغ تومانی ثبت‌شده نمایش داده شده است.</p>";
                }
                if ($unknown > 0) {
                    $t .= "\n<p>ℹ️ " . nformat($unknown, 0) . " سفارش بدون هزینهٔ خرید ثبت‌شده در سود حساب نشد.</p>";
                }
                if ($partial_estimated > 0) {
                    $t .= "\n<p>ℹ️ مبلغ فروش یا هزینهٔ " . nformat($partial_estimated, 0) . " سفارش ناقص از اطلاعات موجود برآورد شد.</p>";
                }
                if ($partial_missing > 0) {
                    $t .= "\n<p>ℹ️ مبلغ " . nformat($partial_missing, 0) . " سفارش ناقص به‌دلیل نبود اطلاعات انجام یا برگشت وجه محاسبه نشد.</p>";
                }

                $t .= "

<h4>💳 مالی و کاربران</h4>
<table bordered striped compact>
" . $r('شارژ موفق', "<b>" . nformat($rep['charged']) . "</b> تومان (" . nformat($rep['charged_count'], 0) . " فاکتور)") . $r('👥 کاربران جدید', nformat($rep['new_users'], 0));
                if ($rep['active_users'] !== null) {
                    $t .= $r('🟢 کاربران فعال', nformat($rep['active_users'], 0));
                }
                $t .= "</table>";

                if ($rep['users']) {
                    $t .= "

<h4>👑 برترین مشتری‌ها</h4>
<table bordered striped compact>
<tr><td align=\"right\"><b>کاربر</b></td><td align=\"right\"><b>سفارش</b></td><td align=\"right\"><b>مبلغ</b></td></tr>
";
                    foreach ($rep['users'] as $u) {
                        $t .= "<tr><td align=\"right\"><a href=\"tg://user?id={$u['user_id']}\">{$u['user_id']}</a></td><td align=\"right\">" . nformat($u['orders'], 0) . "</td><td align=\"right\">" . nformat($u['spent']) . "</td></tr>\n";
                    }
                    $t .= "</table>";
                }
                if ($rep['loss']['count'] > 0) {
                    $t .= "

<h4>⚠️ قیمت‌گذاری فعلی زیر قیمت خرید (" . nformat($rep['loss']['count'], 0) . " محصول، تومان)</h4>
<table bordered striped compact>
<tr><td align=\"right\"><b>محصول</b></td><td align=\"right\"><b>فروش</b></td><td align=\"right\"><b>تمام‌شده</b></td><td align=\"right\"><b>ضرر</b></td></tr>
";
                    foreach ($rep['loss']['rows'] as $p) {
                        $t .= "<tr><td align=\"right\">" . escapeHtml((string) $p['name']) . "</td><td align=\"right\">" . nformat($p['sell']) . "</td><td align=\"right\">" . nformat($p['cost']) . "</td><td align=\"right\">" . nformat($p['loss']) . "</td></tr>\n";
                    }
                    $t .= "</table>";
                }
                $t .= "
<hr/>
<footer>📅 " . jdate('Y/m/d - H:i:s') . "</footer>";
                break;
            case 'activity':
                $t = "<h3>📈 فعالیت روزانه کاربران</h3>
<table bordered striped compact>
<tr><td align=\"right\"><b>روز</b></td><td align=\"right\"><b>فعال</b></td><td align=\"right\"><b>جدید</b></td><td align=\"right\"><b>سفارش</b></td><td align=\"right\"><b>فروش</b></td><td align=\"right\"><b>شارژ</b></td></tr>
";
                foreach ($data['rows'] as $row) {
                    $t .= "<tr><td align=\"right\">" . jdate('m/d l', $row['ts']) . "</td><td align=\"right\">" . ($row['active'] === null ? '—' : nformat($row['active'], 0)) . "</td><td align=\"right\">" . nformat($row['new'], 0) . "</td><td align=\"right\">" . nformat($row['orders'], 0) . "</td><td align=\"right\">" . nformat($row['sales'], 0) . "</td><td align=\"right\">" . nformat($row['charged'], 0) . "</td></tr>\n";
                }
                $t .= "</table>

<table bordered compact>
<tr><td align=\"right\">فعال امروز</td><td align=\"right\"><b>" . nformat($data['today'], 0) . "</b></td></tr>
<tr><td align=\"right\">فعال در ۷ روز اخیر</td><td align=\"right\"><b>" . nformat($data['week'], 0) . "</b></td></tr>
<tr><td align=\"right\">فعال در ۳۰ روز اخیر</td><td align=\"right\"><b>" . nformat($data['month'], 0) . "</b></td></tr>
<tr><td align=\"right\">بدون فعالیت بیش از ۳۰ روز</td><td align=\"right\">" . nformat($data['inactive'], 0) . "</td></tr>
<tr><td align=\"right\">کل کاربران</td><td align=\"right\">" . nformat($data['total_users'], 0) . "</td></tr>
</table>
<p>ℹ️ «فعال» یعنی کاربر در آن بازه حداقل یک پیام داده یا دکمه زده. تعداد فعالِ هر روز" . ($data['tracked_since'] ? " از " . jdate('Y/m/d', $data['tracked_since']) . " به بعد" : "") . " ذخیره می‌شود و برای روزهای قبل از آن «—» است.</p>";
                $t .= "\n<footer>📅 " . jdate('Y/m/d - H:i:s') . "</footer>";
                break;
            case 'orders_list':
                [$res, $filter, $q] = $data;
                if ($filter === 's') {
                    $title = '🔍 نتیجه جستجو: ' . escapeHtml($q);
                } else {
                    $title = '🛒 سفارشات — ' . (orders_list_filters()[$filter] ?? '');
                }
                $t = "<h3>{$title}</h3>
<p>" . nformat($res['total'], 0) . " سفارش · صفحه " . ($res['page'] + 1) . " از {$res['pages']}</p>";
                if (isset($res['discount_buyers'])) {
                    $t .= "\n<p>👤 " . nformat($res['discount_buyers'], 0) . " کاربر از کد تخفیف خرید استفاده کرده‌اند.</p>";
                }
                if ($res['rows']) {
                    $t .= "
<table bordered striped compact>
<tr><td align=\"right\"><b>سفارش</b></td><td align=\"right\"><b>کاربر</b></td><td align=\"right\"><b>تعداد · مبلغ</b></td><td align=\"right\"><b>وضعیت</b></td><td align=\"right\"><b>زمان گذشته از ثبت</b></td></tr>
";
                    foreach ($res['rows'] as $row) {
                        $d = json_decode((string) $row['product'], true) ?: [];
                        $product = escapeHtml((string) ($d['product'] ?? ''));
                        $discount = order_discount_details($row);
                        $discount_label = $discount ? '<br/>🎟 ' . nformat($discount['discount']) . ' تومان تخفیف' : '';
                        $t .= "<tr><td align=\"right\"><b>{$product}</b><br/>#{$row['id']}</td><td align=\"right\"><a href=\"tg://user?id={$row['user_id']}\">{$row['user_id']}</a></td><td align=\"right\">" . nformat($row['count'], 0) . " · " . nformat($row['price']) . "{$discount_label}</td><td align=\"right\">" . order_status_label($row['status']) . "</td><td align=\"right\">" . age_text(time() - (int) $row['date']) . "</td></tr>\n";
                    }
                    $t .= "</table>
<p>برای دیدن جزئیات هر سفارش روی شماره‌اش بزنید.</p>";
                } else {
                    $t .= "\n<p>✅ سفارشی پیدا نشد.</p>";
                }
                break;
            case 'order_view':
                $order = $data;
                $d = json_decode((string) $order['product'], true) ?: [];
                $extra = json_decode((string) $order['extra_data'], true) ?: [];
                $api_name = $order['api'] === 'noapi' ? 'دستی' : escapeHtml((string) json_decode($order['api']));
                $r = function ($label, $value) {
                    return "<tr><td align=\"right\">{$label}</td><td align=\"right\">{$value}</td></tr>\n";
                };
                $t = "<h3>🛒 سفارش #{$order['id']}</h3>
<table bordered striped compact>
" . $r('وضعیت', order_status_label($order['status'])) . $r('کاربر', "<a href=\"tg://user?id={$order['user_id']}\">{$order['user_id']}</a>") . $r('محصول', escapeHtml((string) ($d['product'] ?? ''))) . $r('دسته', escapeHtml(implode(' › ', (array) ($d['category'] ?? [])))) . $r('تعداد', nformat($order['count'], 0)) . $r('مبلغ', nformat($order['price']) . " تومان") . $r('لینک', '<code>' . escapeHtml((string) $order['link']) . '</code>') . $r('وب‌سرویس', $api_name);
                $discount = order_discount_details($order);
                if ($discount !== null) {
                    $t .= $r('کد تخفیف', '<code>' . escapeHtml((string) $discount['code']) . '</code>')
                        . $r('مبلغ قبل از تخفیف', nformat($discount['price']) . ' تومان')
                        . $r('مبلغ تخفیف', nformat($discount['discount']) . ' تومان');
                }
                if ($order['code_api'] && $order['code_api'] != '0') {
                    $t .= $r('کد پیگیری وب‌سرویس', '<code>' . escapeHtml((string) $order['code_api']) . '</code>');
                }
                if ($order['api'] !== 'noapi') {
                    $last_checked_at = (int) ($order['last_checked_at'] ?? 0);
                    $t .= $r('آخرین بررسی', $last_checked_at > 0 ? jdate('Y/m/d - H:i', $last_checked_at) : 'هنوز بررسی نشده');
                }
                $details = (json_decode((string) ($order['provider_result'] ?? ''), true) ?: []) + $extra;
                if (!empty($order['sent_at'])) {
                    $t .= $r('زمان ارسال به وب‌سرویس', jdate('Y/m/d H:i:s', $order['sent_at']));
                }
                if (!empty($order['closed_at'])) {
                    $t .= $r('زمان پایان سفارش', jdate('Y/m/d H:i:s', $order['closed_at']));
                }
                if (isset($details['start_count'])) {
                    $t .= $r('شروع', nformat($details['start_count'], 0));
                }
                if (isset($details['remains'])) {
                    $t .= $r('باقی‌مانده', nformat($details['remains'], 0));
                }
                if (!empty($order['refund_amount'])) {
                    $t .= $r('برگشت به کیف پول', nformat($order['refund_amount']) . " تومان");
                }
                if (!empty($details['error'])) {
                    $t .= $r('آخرین خطای ارسال', escapeHtml(mb_substr((string) $details['error'], 0, 400)));
                }
                $t .= $r('📅 ثبت', jdate('Y/m/d - H:i', $order['date']) . ' (' . age_text(time() - (int) $order['date']) . ' پیش)') . "</table>";
                break;
            case 'order_search_prompt':
                $t = "🔍 شماره یا هشتگ سفارش (مثل 1000 یا <code>#order_1000</code>)، آیدی کاربر، کد پیگیری وب‌سرویس، بخشی از لینک یا نام محصول را بفرستید:";
                break;
            case 'order_retry_check':
                $t = 'قبل از ارسال دوباره، در پنل وب‌سرویس بررسی کنید که سفارش ثبت نشده باشد.';
                break;
            case 'order_retry_queued':
                $t = 'سفارش ریست شد و دوباره در صف ارسال قرار گرفت.';
                break;
            case 'order_action_stale':
                $t = 'وضعیت سفارش تغییر کرده است. دکمهٔ وضعیت را بررسی کنید.';
                break;
            case 'order_link_prompt':
                $t = "کد پیگیری سفارش #{$data} را از پنل وب‌سرویس بفرستید.";
                break;
            case 'order_link_private':
                $t = 'کد پیگیری را در گفت‌وگوی خصوصی با ربات بفرستید.';
                break;
            case 'order_link_invalid':
                $t = 'کد پیگیری وب‌سرویس معتبر نیست.';
                break;
            case 'order_link_unverified':
                $t = 'وب‌سرویس این کد را تأیید نکرد یا کد به سفارش دیگری وصل است.';
                break;
            case 'order_link_done':
                $t = 'کد وب‌سرویس ثبت شد و استعلام سفارش ادامه پیدا می‌کند.';
                break;
            case 'edit_text_opt':
                [$label, $option] = $data;
                $t = "✏️ متن جدید «{$label}» را بفرستید (حداکثر ۳۸۰۰ کاراکتر).

کاربران آن را از منوی «پشتیبانی» می‌بینند و دکمه‌اش فقط وقتی متنی ثبت شده باشد نمایش داده می‌شود. برای حذف، عدد 0 را بفرستید.

" . $GLOBALS['key_admin']['html_input_help'];
                if ($option === 'rules_text') {
                    $t .= "\n\n⚠️ تا وقتی قوانین ثبت شده باشد، هر کاربر قبل از اولین سفارش باید آن را بپذیرد (کاربران فعلی هم یک بار از آن‌ها خواسته می‌شود). با حذف متن، این الزام برداشته می‌شود.";
                }
                break;
            case 'edit_text_opt_long':
                $t = "❌ متن خیلی طولانی است. حداکثر ۳۸۰۰ کاراکتر.";
                break;
            case 'edit_text_opt_ok':
                $t = "✅ متن {$data} ثبت شد.";
                break;
            case 'edit_text_opt_deleted':
                $t = "✅ متن {$data} حذف شد و دکمه‌اش از منوی کاربر برداشته شد.";
                break;
            case 'cron_status':
                $cron = $data[0] ? jdate('Y/m/d , H:i', $data[0]) : 'هنوز اجرا نشده';
                $cron_done = $data[1] ? jdate('Y/m/d , H:i', $data[1]) : 'هنوز اجرا نشده';
                $cron_auto = $data[2] ? jdate('Y/m/d , H:i', $data[2]) : 'هنوز اجرا نشده';
                $t = "<h3>⏰ آخرین اجرای کرون‌ها</h3>
<p>📤 کرون همگانی: $cron</p>
<p>📦 کرون سفارش‌ها: $cron_done</p>
<p>⚙️ کرون خودکار: $cron_auto</p>
<p>برای دریافت لینک کرون‌ها، دستور /cron_link را بفرستید.</p>";
                break;
            case 'status':
                $s = date('s');
                $t = "🔍 انتخاب کنید:
گزینه‌هایی که دارای (*) هستند، دارای گزینه‌های زیرمجموعه هستند. برای مشاهده، روی اسم آنها کلیک کنید. $s";
                break;
            case 'free_status':
                # rich message (edt_rich_admin) of the "free charge" status panel; $data = section_status['free']
                # same groups and order as its switches ($key_admin['switch_groups']['free'])
                $data = referral_commission_switches($data);
                $on = function ($name) use ($data) {
                    return off((int) ($data[$name] ?? 0));
                };
                $r = function ($label, $value) {
                    return "<tr><td align=\"right\">{$label}</td><td align=\"right\">{$value}</td></tr>
";
                };
                $cap_label = fn($max) => $max > 0 ? nformat($max, 10) . ' تومان' : 'بدون سقف';

                $t = "<h3>🎁 شارژ رایگان</h3>
<p>هر بخش را با دکمه‌های زیر روشن یا خاموش کنید. گزینه‌های ↲ به گزینه‌ی بالای خودشان وابسته‌اند و فقط وقتی آن روشن باشد اثر دارند.</p>

<h4>📥 هدیه ورود</h4>
<table bordered striped compact>
" . $r('وضعیت', $on('gift_start')) . $r('مبلغ', nformat(get_option('gift_start', 0)) . " تومان") . "</table>
<p>به کاربر جدید، همان لحظه‌ی اولین ورود به ربات.</p>

<h4>👥 هدیه دعوت</h4>
<table bordered striped compact>
" . $r('وضعیت', $on('gift_referral')) . $r('مبلغ', nformat(get_option('gift_referral', 0)) . " تومان") . "</table>
<p>یک‌بار به معرف، وقتی زیرمجموعه وارد ربات شود.</p>

<h4>💰 پورسانت</h4>
<table bordered striped compact>
" . $r('وضعیت', $on('gift_payment'))
                    . $r('↲ پورسانت سفارش 🛒', $on('gift_order'))
                    . $r('درصد سفارش', nformat(referral_commission_option('gift_order_percent'), 10) . '٪')
                    . $r('سقف هر سفارش', $cap_label(referral_commission_option('gift_order_max')))
                    . $r('↲ پورسانت شارژ حساب 💳', $on('gift_payment_charge'))
                    . $r('درصد شارژ', nformat(referral_commission_option('gift_payment_charge_percent'), 10) . '٪')
                    . $r('سقف هر شارژ', $cap_label(referral_commission_option('gift_payment_charge_max'))) . "</table>";
                $t .= "<p>وقتی کلید اصلی «پورسانت» روشن باشد، می‌توانید پورسانت سفارش تکمیل‌شده و شارژ حساب را هم‌زمان یا جداگانه فعال کنید.</p>
<table bordered striped compact>
" . $r('↲ 🇮🇷 درگاه آنلاین', $on('gift_src_iran')) . $r('↲ 💎 شارژ ارزی', $on('gift_src_crypto')) . $r('↲ ⭐️ شارژ استارز', $on('gift_src_starz')) . $r('↲ 💳 شارژ کارت', $on('gift_src_card')) . "</table>
<p>با روشن‌کردن «پورسانت شارژ حساب»، پورسانت برای روش‌های شارژ فعال در جدول بالا پرداخت می‌شود.</p>";
                $t .= "

<h4>🔐 احراز شماره زیرمجموعه</h4>
<table bordered striped compact>
" . $r('احراز شماره', $on('number')) . $r('↲ پیامک احراز 📨', $on('sms')) . "</table>
<p>وقتی روشن است، هدیه‌ی دعوت و پورسانت بعد از تایید شماره‌ی زیرمجموعه شروع می‌شود. با پیامک احراز، شماره با کد پیامکی هم تایید می‌شود.</p>

<h4>👛 کیف هدیه</h4>
<table bordered striped compact>
" . $r('برداشت درآمد 💸', $on('withdraw_balance')) . $r('انتقال به موجودی 💰', $on('change_gift_balance')) . "</table>";
                break;
            case 'sendall_1':
                $t = "📤 انتخاب کنید:";
                if ($data) {
                    $t .= "\n\n⏳ یک ارسال همگانی در صف/در حال اجراست.\nبرای مشاهده وضعیت، لغو یا توقف آن، روی دکمه «📊 وضعیت ارسال همگانی» بزنید.";
                }
                break;
            case 'sendall_2':
                $t = "✉️ پیام خود را وارد کنید:";
                if ($data) {
                    $t = "👥 مخاطبان: {$data}\n\n" . $t;
                }
                break;
            case 'sendall_3':
                $t = "🔄 پیام خود را فروارد کنید:";
                if ($data) {
                    $t = "👥 مخاطبان: {$data}\n\n" . $t;
                }
                break;
            case 'sendall_target':
                $t = '🎯 نوع ارسال هدفمند را انتخاب کنید.';
                break;
            case 'sendall_activity_required':
                $t = 'یک گروه بر اساس فعالیت کاربران انتخاب کنید.';
                break;
            case 'sendall_audience':
                $mode = $data[0] === 'sendall_3' ? 'فوروارد' : 'ارسال پیام';
                $t = "👥 مخاطبان {$mode} را بر اساس فعالیت انتخاب کنید.";
                if (isset($data[1])) {
                    $count = number_format($data[1]);
                    $t .= "\n\nتعداد مخاطبان: {$count} نفر";
                }
                break;
            case 'sendall_audience_empty':
                $t = 'هیچ کاربری با این فیلترها برای ارسال پیدا نشد.';
                break;
            case 'sendall_audience_stats':
                [$stats, $selection] = $data;
                $total = number_format($stats['total']);
                $blocked = number_format($stats['blocked_bot']);
                $t = "👥 آمار مخاطبان ارسال همگانی\n\nهمهٔ کاربران در دسترس: {$total} نفر\nبلاک ربات یا حساب غیرفعال: {$blocked} نفر";
                $t .= "\n\n<b>فعالیت کاربران</b>";
                foreach (broadcast_filter_options()['activity'] as $value => $label) {
                    $count = number_format($stats["activity_{$value}"]);
                    $t .= "\n{$label}: {$count} نفر";
                }
                if ($selection !== null) {
                    $count = number_format($selection['count']);
                    $t .= "\n\n<b>انتخاب فعلی شما</b>\n{$selection['label']}: {$count} نفر";
                }
                break;
            case 'sendall_4':
                $sall = $data[0];
                $fall = $data[1];
                $t =  "📤 تعداد پیام همگانی: {$sall}
🔄 تعداد فروارد همگانی: {$fall}
لطفاً انتخاب کنید:";
                break;
            case 'sendall_5':
                $t = "✅ پیام به صف ارسال اضافه شد.";
                break;
            case 'sendall_6':
                $t = "⏳ یک پیام در صف ارسال است. لطفاً دقایقی دیگر امتحان کنید.
برای مشاهده وضعیت، لغو یا توقف آن، روی دکمه «📊 وضعیت ارسال همگانی» بزنید.";
                break;
            case 'sendall_album_preview':
                $count = $data[0] ?? 0;
                $caption = $data[1] ?? '';
                $cap_line = $caption !== '' ? "\n📝 کپشن: " . escapeHtml($caption) : '';
                $t = "📸 آلبوم آماده ارسال:
🖼 تعداد عکس: {$count}{$cap_line}
عکس‌های بیشتر ارسال کنید یا دکمه تأیید را بزنید:";
                break;
            case 'sendall_fwd_album_preview':
                $count = $data ?? 0;
                $t = "🔄 آلبوم آماده فوروارد:
📦 تعداد پیام: {$count}
اگر پیام دیگری از این آلبوم مانده، صبر کنید تا دریافت شود، سپس دکمه تأیید را بزنید:";
                break;
            case 'sendall_7':
                [$current, $limit] = $data;
                $t = "🔢 عدد فعلی: {$current}
برای تغییر، عدد جدید را تا سقف {$limit} ارسال کنید.
محدودیت تلگرام برای ارسال پیام و غیره 30 درخواست در هر ثانیه است.";
                break;
            case 'sendall_8':
                [$current, $limit] = $data;
                $t = "🔢 عدد فعلی: {$current}
برای تغییر، عدد جدید را تا سقف {$limit} ارسال کنید.
محدودیت تلگرام برای فوروارد 2000 فوروارد در هر ساعت است.";
                break;
            case 'sendall_batch_limit':
                $t = "حداکثر مقدار مجاز {$data} است. عدد جدید را ارسال کنید.";
                break;
            case 'sendall_9':
                $t = "✅ {$data} ثبت شد.";
                break;
            case 'error_sendall':
                $t = "لطفا پیام مورد نظر خود را ارسال کنید";
                break;
            case 'sendall_status':
                $type_label = $data[0];
                $sent = $data[1];
                $total = $data[2];
                $remaining = $data[3];
                $status_label = $data[4];
                $last = $data[5] ? jdate('Y/m/d H:i', $data[5]) : '-';
                $audience = $data[6];
                $failed = $data[7] ? "\n⚠️ ارسال ناموفق: {$data[7]} نفر" : '';
                $estimated_finish = isset($data[8]) ? jdate('Y/m/d H:i', $data[8]) : 'فعلاً نامشخص';
                $percent = $total > 0 ? round(($sent / $total) * 100) : 0;
                $t = "📊 وضعیت ارسال همگانی

📨 نوع پیام: {$type_label}
👥 مخاطبان: {$audience}
📶 وضعیت: {$status_label}
✅ ارسال شده: {$sent} از {$total} نفر ({$percent}٪)
⏳ باقی‌مانده: {$remaining} نفر{$failed}
🕐 آخرین فعالیت: {$last}
🏁 پایان تقریبی: {$estimated_finish}";
                break;
            case 'sendall_status_empty':
                $t = "در حال حاضر هیچ ارسال همگانی در صف یا در حال اجرا نیست.";
                break;
            case 'sendall_invalid_info':
                $t = 'اطلاعات این ارسال همگانی ناقص یا نامعتبر است.';
                break;
            case 'sendall_payload_too_large':
                $t = 'حجم پیام برای صف ارسال همگانی زیاد است. پیام را کوتاه‌تر کنید یا در چند ارسال جداگانه بفرستید.';
                break;
            case 'sendall_preview_failed':
                $t = 'پیش‌نمایش ارسال همگانی به مقصد نرسید.';
                break;
            case 'sendall_preview_sent':
                $t = "✅ نمونه پیام برای شما ارسال شد.";
                break;
            case 'sendall_paused':
                $t = "⏸ ارسال متوقف شد. با دکمه «ادامه ارسال» می‌توانید آن را از سرجای متوقف‌شده ادامه دهید.";
                break;
            case 'sendall_resumed':
                $t = "▶️ ارسال ادامه یافت.";
                break;
            case 'sendall_cancelled':
                $t = "❌ ارسال همگانی به طور کامل لغو شد.";
                break;
            case 'sendall_album_added':
                $count = $data;
                $t = "✅ آلبوم {$count} عکسه به صف همگانی اضافه شد.";
                break;
            case 'sendall_fwd_album_added':
                $count = $data;
                $t = "✅ آلبوم {$count} پیامی به صف فوروارد همگانی اضافه شد.";
                break;
            case 'sendall_photo_added':
                $t = "✅ عکس به صف همگانی اضافه شد.";
                break;
            case 'sendall_album_cancelled':
                $t = "❌ ارسال آلبوم لغو شد.";
                break;
            case 'userinfo_1':
                $t = "🔍 لطفاً آیدی شخص مورد نظر یا شماره همراه آن را وارد کنید:";
                break;
            case 'userinfo_2':
                $userinfo = $data[0];
                $id = $userinfo['user_id'];
                $full_name = escapeHtml((string) ($data[1]['user']['first_name'] ?? ''));
                $name = "<a href=\"tg://user?id={$id}\">{$full_name}</a>";
                $banres = $userinfo['block'] ? '🚫 مسدود است' : '✅ مسدود نیست';
                $ref = $userinfo['referral_id'] ? '<code>' . $userinfo['referral_id'] . '</code>' : '❌ ندارد';
                $cards = user_payment_cards($userinfo);
                $card = $cards ? '<code>' . implode('</code>، <code>', $cards) . '</code>' : '❌ ثبت نشده';
                if (str_ends_with((string) $userinfo['number'], 'off')) {
                    $number = '<code>' . escapeHtml(substr($userinfo['number'], 0, -3)) . '</code> · تأیید نشده';
                } elseif (!$userinfo['number']) {
                    $number = '❌ ثبت نشده';
                } else {
                    $number = '<code>' . escapeHtml($userinfo['number']) . '</code>';
                }
                if (get_user_setting((int) $id, 'phone_verification') === 'exempt') {
                    $number .= ' · معاف از احراز شماره';
                } elseif (user_needs_phone_verification($userinfo, false)) {
                    $number .= ' · نیاز به احراز دوباره';
                }
                [$last_msg] = last_msg_state($userinfo['last_msg']);
                $lastmsg = jdate('Y/m/d - H:i:s', $last_msg);
                $date = jdate('Y/m/d - H:i', $userinfo['join_date']);
                $now = jdate('Y/m/d - H:i:s');
                foreach (['balance', 'amount_paid', 'amount_spent', 'gift', 'gift_referral', 'gift_payment'] as $money_field) {
                    $userinfo[$money_field] = nformat($userinfo[$money_field] ?? 0);
                }

                $r = function ($label, $value) {
                    return "<tr><td align=\"right\">{$label}</td><td align=\"right\">{$value}</td></tr>\n";
                };
                $t = "<h3>👤 اطلاعات کاربر</h3>
<table bordered striped compact>
" . $r('نام', $name) . $r('شناسه', "<code>{$id}</code>") . $r('🚫 وضعیت بن', $banres) . $r('📅 تاریخ عضویت', $date) . $r('🕒 آخرین آنلاین', $lastmsg) . "</table>

<h4>💰 مالی</h4>
<table bordered striped compact>
" . $r('موجودی', "<b>{$userinfo['balance']}</b> تومان") . $r('💵 مبلغ پرداختی', "{$userinfo['amount_paid']} تومان") . $r('💸 موجودی خرج‌شده', "{$userinfo['amount_spent']} تومان") . $r('📝 تعداد سفارشات', $userinfo['number_order']) . $r('🎁 تخفیف شخصی', "{$userinfo['discount']}%") . $r('💰 درآمد (هدیه)', "{$userinfo['gift']} تومان") . "</table>

<h4>📞 احراز هویت</h4>
<table bordered striped compact>
" . $r('شماره', $number) . $r('💳 کارت', $card) . "</table>

<h4>👥 زیرمجموعه</h4>
<table bordered striped compact>
" . $r('معرف', $ref) . $r('تعداد زیرمجموعه', $userinfo['referral']) . $r('🎁 هدیه زیرمجموعه‌گیری', "{$userinfo['gift_referral']} تومان") . $r('💸 پورسانت زیرمجموعه‌ها', "{$userinfo['gift_payment']} تومان") . "</table>

<hr/>
<p>📅 تاریخ مشاهده: {$now}</p>
<footer>@{$idbot}</footer>";
                break;
            case 'userinfo_3':
                $t = "🔍 انتخاب کنید:";
                break;
            case 'userinfo_4':
                $t = "❌ این کاربر عضو ربات نمی‌باشد.";
                break;
            case 'userinfo_search_invalid':
                $t = 'آیدی عددی یا شمارهٔ همراه کاربر را وارد کنید.';
                break;
            case 'userinfo_choose_action':
                $t = 'یکی از دکمه‌های همین منو را انتخاب کنید.';
                break;
            case 'userinfo_action_expired':
                $t = 'این تأیید دیگر معتبر نیست. گزینهٔ موردنظر را دوباره انتخاب کنید.';
                break;
            case 'userinfo_confirmation_required':
                $t = 'برای ثبت تغییر، تأیید را بزنید یا به منوی قبل برگردید.';
                break;
            case 'userinfo_save_failed':
                $t = 'تغییر ثبت نشد. دوباره تلاش کنید.';
                break;
            case 'userinfo_5':
                $t = "✉️ پیام خود را ارسال کنید:";
                break;
            case 'userinfo_message_invalid':
                $t = 'متن، عکس، ویدیو، صدا یا فایل بفرستید.';
                break;
            case 'userinfo_message_failed':
                $t = 'ارسال پیام به کاربر ناموفق بود. دوباره تلاش کنید.';
                break;
            case 'userinfo_6':
                $t = '🔢 درصد تخفیف را به‌صورت عدد صحیح از ۰ تا ۱۰۰ وارد کنید. صفر یعنی بدون تخفیف.';
                break;
            case 'userinfo_7':
                $t = "💰 مقدار تومان برای افزایش را ارسال کنید:";
                break;
            case 'userinfo_8':
                $t = "💸 مقدار تومان برای کاهش را ارسال کنید:";
                break;
            case 'userinfo_9':
                $t = '💳 شمارهٔ کارت جدید را به‌صورت عدد ۱۶ تا ۱۹ رقمی بفرستید.';
                break;
            case 'userinfo_10':
                $t = '📞 شمارهٔ همراه کاربر را بفرستید یا یکی از گزینه‌های احراز شماره را انتخاب کنید.';
                if ($data === 'exempt') {
                    $t .= "\nکاربر اکنون از احراز شماره معاف است.";
                } elseif ($data === 'required') {
                    $t .= "\nاحراز شماره برای این کاربر الزامی است.";
                }
                break;
            case 'userinfo_phone_exempt':
                $t = '✅ درخواست احراز شماره برای این کاربر غیرفعال شد.';
                break;
            case 'userinfo_phone_required':
                $t = '✅ تأیید شمارهٔ قبلی برداشته شد. کاربر هنگام ورود به مسیر احراز شماره، دوباره شماره‌اش را تأیید می‌کند.';
                break;
            case 'userinfo_phone_invalid':
                $t = '❌ شمارهٔ همراه را با ۰۹ یا با کد کشور مانند ‎+98 وارد کنید.';
                break;
            case 'userinfo_phone_duplicate':
                $t = 'این شماره برای کاربر دیگری ثبت شده است.';
                break;
            case 'userinfo_cards':
                $t = $data ? "💳 کارت‌های تأییدشدهٔ کاربر\n\n<code>" . implode("</code>\n<code>", $data) . '</code>'
                    : '💳 کاربر کارت تأییدشده‌ای ندارد.';
                break;
            case 'userinfo_card_remove':
                $t = 'شمارهٔ کارتی را که می‌خواهید حذف کنید بفرستید. با حذف آخرین کارت، محدودیت‌های احراز کارت دوباره اعمال می‌شوند.';
                break;
            case 'userinfo_card_invalid':
                $t = '❌ شمارهٔ کارت باید ۱۶ تا ۱۹ رقم باشد.';
                break;
            case 'userinfo_card_duplicate':
                $t = 'این کارت برای کاربر ثبت شده است.';
                break;
            case 'userinfo_card_missing':
                $t = 'کارت موردنظر برای این کاربر ثبت نشده است.';
                break;
            case 'userinfo_card_added':
                $t = '✅ کارت به فهرست کارت‌های تأییدشده اضافه شد.';
                break;
            case 'userinfo_card_removed':
                $t = '✅ کارت حذف شد.';
                break;
            case 'userinfo_11':
                $t = "👥 آیدی عددی معرف کاربر را وارد کنید. در صورت وارد کردن 0، کاربر بدون معرف محاسبه می‌شود.";
                break;
            case 'userinfo_ref_invalid':
                $t = 'آیدی عددیِ یک کاربر دیگر را وارد کنید یا برای حذف معرف ۰ بفرستید.';
                break;
            case 'userinfo_ref_missing':
                $t = 'کاربری با آیدی واردشده برای معرف پیدا نشد.';
                break;
            case 'userinfo_12':
                $t = "🚫 مسدود شد.";
                break;
            case 'userinfo_13':
                $t = "✅ مسدودیت برداشته شد.";
                break;
            case 'userinfo_14':
                $t = "✅ پیام با موفقیت ارسال شد.";
                break;
            case 'userinfo_15':
                $t = "✅ $data% برای کاربر ثبت شد.";
                break;
            case 'userinfo_16':
                $t = '🔢 درصد تخفیف باید عددی صحیح بین ۰ تا ۱۰۰ باشد.';
                break;
            case 'userinfo_invalid_balance_amount':
                $t = '💰 مبلغ را به تومان و به‌صورت عددی بزرگ‌تر از صفر وارد کنید. برای مثال ۵۰٬۰۰۰ را بفرستید.';
                break;
            case 'userinfo_payments':
                $result = $data[0];
                $id = $data[1];
                $nex = $data[2];
                $page = $data[3];
                $c = $data[4];
                if ($result) {
                    $npage = $nex / $page;
                    $ppage = ceil($c / $page);
                    $tx = "<h3>💳 پرداخت‌های اخیر کاربر <code>{$id}</code></h3>
<p>صفحه {$npage} از {$ppage}</p>
<table bordered striped compact>
<tr><td align=\"right\"><b>وضعیت</b></td><td align=\"right\"><b>مبلغ</b></td><td align=\"right\"><b>درگاه</b></td><td align=\"right\"><b>کد</b></td><td align=\"right\"><b>تاریخ</b></td></tr>
";
                    foreach ($result as $row) {
                        $date = jdate('Y/m/d H:i', $row['date']);
                        $decode_data = json_decode($row['data'], true);
                        $ip = !empty($decode_data['ip']) ? escapeHtml((string) $decode_data['ip']) : '';
                        $amount = nformat($row['amount']);
                        $gateway = escapeHtml((string) $row['getway']);
                        $codes = '#' . $row['id'];
                        if ($row['type'] == 'payment_offline') {
                            $stp = [0 => '❌ رد شده', 1 => '✅ تایید شده', 2 => '⏳ منتظر بررسی'][$row['status']] ?? $row['status'];
                            $gateway = '💳 کارت به کارت';
                        } elseif ($row['status'] == 1) {
                            $stp = '✅ موفق';
                            $codes = '#' . $row['id'] . ($row['tracking_code'] ? '<br/><code>' . escapeHtml((string) $row['tracking_code']) . '</code>' : '');
                        } else {
                            $stp = [
                                0 => '❌ ناموفق',
                                2 => '⏳ منتظر پرداخت',
                                3 => '⏳ انتظار برگشت',
                                4 => '⌛ منقضی شده',
                            ][$row['status']] ?? $row['status'];
                        }
                        if ($ip !== '') {
                            $gateway .= "<br/>🌐 {$ip}";
                        }
                        $tx .= "<tr><td align=\"right\">{$stp}</td><td align=\"right\">{$amount}</td><td align=\"right\">{$gateway}</td><td align=\"right\">{$codes}</td><td align=\"right\">{$date}</td></tr>\n";
                    }
                    $tx .= "</table>";
                } else {
                    $tx = "❌ پرداختی وجود ندارد.";
                }
                $t = $tx;
                break;
            case 'userinfo_orders':
                $result = $data[0];
                $id = $data[1];
                $nex = $data[2];
                $page = $data[3];
                $c = $data[4];
                if ($result) {
                    $npage = $nex / $page;
                    $ppage = ceil($c / $page);
                    $status_names = [
                        'pending' => '⏳ در انتظار',
                        'waiting' => '⏳ منتظر تایید',
                        'in progress' => '🔄 در حال انجام',
                        'completed' => '✅ تکمیل شد',
                        'partial' => '⚠️ نیمه‌کاره',
                        'canceled' => '❌ لغو شد',
                        'error' => '❗ خطا',
                    ];
                    $tx = "<h3>🛒 سفارش‌های اخیر کاربر <code>{$id}</code></h3>
<p>صفحه {$npage} از {$ppage}</p>
<table bordered striped compact>
<tr><td align=\"right\"><b>سفارش</b></td><td align=\"right\"><b>تعداد</b></td><td align=\"right\"><b>مبلغ</b></td><td align=\"right\"><b>وضعیت</b></td><td align=\"right\"><b>تاریخ</b></td></tr>
";
                    foreach ($result as $row) {
                        $d = json_decode($row['product'], 1) ?: [];
                        $cat = escapeHtml(implode(' › ', (array) ($d['category'] ?? [])));
                        $product = escapeHtml((string) ($d['product'] ?? ''));
                        $link = mb_substr((string) $row['link'], 0, 60);
                        $date = jdate('Y/m/d H:i', $row['date']);
                        $status = $status_names[$row['status']] ?? escapeHtml((string) $row['status']);
                        $price = nformat($row['price']);
                        $tx .= "<tr><td align=\"right\"><b>{$product}</b><br/>{$cat}<br/>#{$row['id']} · <code>" . escapeHtml($link) . "</code></td><td align=\"right\">{$row['count']}</td><td align=\"right\">{$price}</td><td align=\"right\">{$status}</td><td align=\"right\">{$date}</td></tr>\n";
                    }
                    $tx .= "</table>";
                } else {
                    $tx = "❌ کاربر سفارشی ثبت نکرده است.";
                }
                $t = $tx;
                break;
            case 'userinfo_trs':
                $result = $data[0];
                $id = $data[1];
                $nex = $data[2];
                $page = $data[3];
                $c = $data[4];
                if ($result) {
                    $npage = $nex / $page;
                    $ppage = ceil($c / $page);
                    $gift_type_names = [
                        'StartGift' => 'هدیه شروع',
                        'GiftJoin' => 'هدیه معرفی',
                        'GiftPayment' => 'هدیه پرداخت',
                        'GiftOrder' => 'پورسانت سفارش'
                    ];
                    $tx = "<h3>🔄 تراکنش‌های اخیر کاربر <code>{$id}</code></h3>
<p>صفحه {$npage} از {$ppage}</p>
<table bordered striped compact>
<tr><td align=\"right\"><b>نوع</b></td><td align=\"right\"><b>مبلغ</b></td><td align=\"right\"><b>قبل ← بعد</b></td><td align=\"right\"><b>تاریخ</b></td></tr>
";
                    foreach ($result as $row) {
                        $d = json_decode($row['data'], 1) ?: [];
                        $date = jdate('Y/m/d H:i', $row['date']);
                        $amount = nformat($row['amount']);
                        $old = nformat($d['old'] ?? 0);
                        $new = nformat($d['new'] ?? 0);
                        switch ($row['type']) {
                            case 'gift':
                                $type_text = '🎁 هدیه — ' . ($gift_type_names[$d['type'] ?? ''] ?? escapeHtml((string) ($d['type'] ?? '')));
                                break;
                            case 'gift_move':
                                $type_text = '🔄 انتقال شارژ رایگان به کیف پول';
                                break;
                            case 'gift_payout':
                                $st = [0 => '❌ رد شده', 1 => '✅ تایید شده', 2 => '⏳ منتظر'][$row['status']] ?? $row['status'];
                                $type_text = "💸 برداشت شارژ رایگان — {$st}";
                                break;
                            case 'managment':
                                $admin_action = ($d['type'] ?? '') == 'increase' ? 'افزایش' : 'کاهش';
                                $type_text = "🔧 مدیریت موجودی — {$admin_action}<br/>ادمین: " . ($d['admin'] ?? 'نامشخص');
                                break;
                            case 'send_balance':
                                $type_text = '💸 ارسال موجودی<br/>به کاربر: ' . escapeHtml((string) ($d['type'] ?? ''));
                                break;
                            case 'receive_balance':
                                $type_text = '💵 دریافت موجودی<br/>از کاربر: ' . escapeHtml((string) ($d['type'] ?? ''));
                                break;
                            case 'orders':
                                $type_text = ($d['type'] ?? '') === 'buy' ? '🛒 خرید محصول' : '💳 کسر موجودی';
                                break;
                            case 'orders_back':
                                $type_text = '🔄 بازگشت موجودی سفارش<br/>سفارش: ' . escapeHtml((string) ($d['type'] ?? ''));
                                break;
                            case 'gift_code':
                                $type_text = '🎫 استفاده از کد هدیه';
                                break;
                            default:
                                $type_text = '❓ ' . escapeHtml((string) $row['type']);
                                break;
                        }
                        $tx .= "<tr><td align=\"right\">{$type_text}</td><td align=\"right\">{$amount}</td><td align=\"right\">{$old} ← {$new}</td><td align=\"right\">{$date}</td></tr>\n";
                    }
                    $tx .= "</table>";
                } else {
                    $tx = "❌ کاربر تراکنشی ندارد.";
                }
                $t = $tx;
                break;
            case 'userinfo_20':
                $t = "✅ ثبت شد.";
                break;
            case 'userinfo_21':
                if (!is_array($data)) {
                    $amount = nformat($data, 10);
                    $t = "💰 مبلغ {$amount} تومان را تأیید می‌کنید؟";
                    break;
                }
                [$amount, $decrease] = $data;
                $amount = nformat($amount, 10);
                $action = $decrease ? 'کاهش' : 'افزایش';
                $t = "💰 {$action} موجودی به مبلغ {$amount} تومان را تأیید می‌کنید؟";
                break;
            case 'userinfo_22':
                $card = $data[0];
                $action = $data[1] ? 'حذف' : 'افزودن';
                $t = "💳 {$action} کارت <code>{$card}</code> را تأیید می‌کنید؟";
                break;
            case 'userinfo_23':
                $id = $data[0];
                $q = nformat($data[1]);
                $t = "💸 {$q} تومان از کاربر {$id} کم کردم.";
                break;
            case 'userinfo_24':
                $id = $data[0];
                $q = nformat($data[1]);
                $t = "💰 {$q} تومان به کاربر {$id} اضافه کردم.";
                break;
            case 'group_added':
                $t = "👥 ربات به گروه «" . escapeHtml($data) . "» اضافه شد و در لیست گروه‌ها ثبت شد.

تا وقتی بخشی را به این گروه وصل نکنید، ربات هیچ پیامی را در آن پردازش نمی‌کند. برای تنظیم، دکمه زیر را بزنید.";
                break;
            case 'group_reply_anonymous':
                $t = "⚠️ شما به‌صورت ناشناس (Remain Anonymous) پیام داده‌اید و ربات نمی‌تواند شما را شناسایی کند. این گزینه را در تنظیمات ادمین خود خاموش کنید و دوباره پاسخ دهید.";
                break;
            case 'group_reply_failed':
                $t = "❌ پاسخ ارسال نشد. شاید کاربر ربات را بلاک کرده یا نوع پیام پشتیبانی نمی‌شود (متن، عکس، ویدیو، صدا و فایل پشتیبانی می‌شوند).";
                break;
            case 'group_reply_done':
                $t = "✅ پاسخ توسط {$data} ارسال شد.";
                break;
            case 'grp_list':
                $t = "👥 <b>گروه‌های ربات</b> ({$data})

گروهی که شما ربات را به آن اضافه کنید اینجا ثبت می‌شود (گروه‌هایی که دیگران اضافه کنند خودکار ترک می‌شوند). برای هر گروه می‌توانید بخش‌های ربات (پشتیبانی، سفارشات، خطاها و...) را وصل کنید، یا اگر گروه تاپیک دارد، تاپیک‌ها را خودکار بسازید.";
                if (!$data) {
                    $t .= "\n\nهنوز گروهی ثبت نشده. ربات را به گروه اضافه کنید.";
                }
                break;
            case 'grp_open':
                $g = $data['group'];
                $roles = $data['roles'];
                $kind = $g['is_forum'] ? '🧵 گروه با تاپیک' : '👥 گروه';
                $t = "{$kind}: <b>" . escapeHtml($g['title']) . "</b>
شناسه: <code>{$g['chat_id']}</code>";
                if (!$data['alive']) {
                    $t .= "\n⚠️ ربات به اطلاعات این گروه دسترسی ندارد (شاید از گروه خارج شده).";
                }
                if ($roles) {
                    $t .= "\n\nبخش‌های وصل‌شده:\n• " . implode("\n• ", $roles);
                } else {
                    $t .= "\n\nهیچ بخشی وصل نیست؛ ربات پیام‌های این گروه را نادیده می‌گیرد.";
                }
                $t .= "\n\n🔗 «وصل کردن بخش‌ها»: همه‌ی پیام‌های هر بخش را به همین گروه می‌فرستد.";
                $t .= $g['is_forum']
                    ? "\n🧵 «ساخت خودکار تاپیک‌ها»: برای هر بخش یک تاپیک جدا می‌سازد و وصل می‌کند."
                    : "\n❔ «ساخت خودکار تاپیک‌ها» فقط برای گروهی است که Topics دارد؛ برای راهنما روی همان دکمه بزنید.";
                break;
            case 'grp_roles':
                $t = "🔗 بخش‌هایی که به «" . escapeHtml($data) . "» وصل می‌شوند را انتخاب کنید:

✅ پیام‌های آن بخش به همین گروه می‌آید
❌ جای دیگری است (پیش‌فرض: پیوی مالک)

برای اینکه هر بخش تاپیک جدا داشته باشد از «ساخت خودکار تاپیک‌ها» استفاده کنید.";
                break;
            case 'grp_topics':
                $icons = ['here' => '✅ تاپیک وصل است', 'gone' => '⚠️ تاپیکش حذف شده', 'other' => '↪️ به کانال یا گروه دیگری وصل است', 'none' => '➕ هنوز وصل نیست'];
                $list = '';
                foreach ($data[1] as $topic) {
                    $list .= "\n" . $topic['name'] . ' — ' . $icons[$topic['state']];
                }
                $t = "🧵 تاپیک‌های «" . escapeHtml($data[0]) . "»
{$list}

<b>قبل از شروع (فقط یک بار):</b>
1. در تنظیمات گروه، گزینه‌ی Topics را روشن کنید (گروه سوپرگروه می‌شود).
2. ربات را ادمین گروه کنید و دسترسی «Manage Topics» (مدیریت تاپیک‌ها) را بدهید.
3. به صفحه‌ی گروه برگردید و 🔄 بروزرسانی را بزنید تا ربات Topics را ببیند.

<b>دکمه‌ها:</b>
• هر بخش: فقط همان بخش را به تاپیک وصل می‌کند.
• ✅ تکمیل تاپیک‌ها: بخش‌هایی که تاپیک زنده دارند دست نمی‌خورند، بقیه تاپیک می‌گیرند؛ بخش‌هایی که به کانال یا گروه دیگری وصل‌اند رد می‌شوند.
• 🔁 همه‌ی بخش‌ها: بخش‌های وصل‌شده به جای دیگر را هم به این گروه می‌آورد.

ربات هیچ تاپیکی را پاک نمی‌کند و تاپیکی را که قبلاً برای یک بخش ساخته (و هنوز هست) دوباره نمی‌سازد. تاپیکی که خودتان با دست ساخته‌اید را ربات نمی‌تواند پیدا کند (تلگرام لیست تاپیک‌ها را به ربات نمی‌دهد)؛ اگر هم‌نام دارد، برایش یک تاپیک تازه ساخته می‌شود و می‌توانید تاپیک دستی را پاک کنید.";
                break;
            case 'topic_deleted':
                $t = "⚠️ تاپیک «" . escapeHtml($data[0]) . "» از گروه «" . escapeHtml((string) $data[1]) . "» حذف شده است.

اعلان‌های این بخش از طریق پیام خصوصی برای مدیران مربوط ارسال می‌شوند. برای ساخت دوبارهٔ تاپیک، دکمهٔ زیر را بزنید و همان بخش را انتخاب کنید.";
                break;
            case 'channel_access_error':
                $t = "⚠️ ارسال پیام به کانال یا گروه بخش «" . escapeHtml((string) $data) . "» ناموفق بود.\nدسترسی ارسال پیام ربات را در مقصد بررسی کنید. اعلان از طریق پیام خصوصی برای مدیران مربوط ارسال می‌شود.";
                break;
            case 'cron_late':
                # $data: [cron option => unix time of its last run]
                global $key_admin;
                $jobs = $key_admin['cron_jobs'];
                $units = $key_admin['age_units'];
                $t = "⏰ هشدار کرون‌جاب\n";
                foreach ($data as $option => $last) {
                    $t .= "\n• " . ($jobs[$option] ?? $option) . "\nآخرین اجرا: " . jdate('Y/m/d - H:i', $last) . " (" . age_text(time() - $last) . " " . $units['ago'] . ")";
                }
                $t .= "\n\nلینک کرون‌ها: /cron_link";
                break;
            case 'sendall_unknown_step':
                $t = '❌ این ارسال همگانی نوع ناشناخته دارد.';
                break;
            case 'group_not_listed':
                $t = '⚠️ این گروه در لیست گروه‌های ربات نیست؛ از بخش کانال ← گروه‌ها آن را ثبت کنید.';
                break;
            case 'group_admins_only':
                $t = '⛔️ فقط ادمین‌های ربات می‌توانند از این دکمه‌ها استفاده کنند.';
                break;
            case 'topic_suffix':
                $t = ' — تاپیک ' . $data;
                break;
            case 'topic_set':
                $t = '✅ این تاپیک برای «' . $data . '» تنظیم شد.';
                break;
            case 'grp_topics_result':
                $parts = [
                    'created' => '🆕 تاپیک تازه ساخته و وصل شد',
                    'reused' => '♻️ تاپیکِ قبلی دوباره وصل شد',
                    'kept' => '✔️ از قبل درست بود',
                    'skipped' => '⏭ رد شد (به جای دیگری وصل است)',
                ];
                $t = '';
                foreach ($parts as $part => $title) {
                    if (!empty($data[$part])) {
                        $t .= "\n\n{$title}:\n• " . implode("\n• ", $data[$part]);
                    }
                }
                if ($data['error']) {
                    $t .= "\n\n❌ خطا: " . htmlspecialchars($data['error']) . "\n(گروه باید تاپیک داشته باشد و ربات ادمین با دسترسی «Manage Topics» باشد؛ بعد از اصلاح دوباره امتحان کنید)";
                }
                $t = trim($t) !== '' ? trim($t) : 'تغییری لازم نبود.';
                break;
            case 'grp_del_confirm':
                $t = "🗑 «" . escapeHtml($data['title']) . "» از لیست حذف شود؟
ربات از گروه خارج می‌شود.";
                if ($data['roles']) {
                    $t .= "\n\nاین بخش‌ها به پیش‌فرض (پیوی مالک) برمی‌گردند:\n• " . implode("\n• ", $data['roles']);
                }
                break;
            case 'grp_not_forum':
                $t = "❔ این گروه Topics ندارد. در تنظیمات گروه Topics را روشن کنید، ربات را ادمین با دسترسی Manage Topics کنید و در صفحه‌ی گروه 🔄 بروزرسانی را بزنید.";
                break;
            case 'grp_deleted':
                $t = "✅ حذف شد.";
                break;
            case 'error_group_not_listed':
                $t = "❌ این گروه در لیست گروه‌های ربات نیست. ابتدا خودتان ربات را به گروه اضافه کنید، سپس از بخش «گروه‌ها» آن را وصل کنید.";
                break;
            case 'error_lock_notfound':
                $t = "❌ پیدا نشد. ربات باید عضو و ادمین آن باشد، یا @یوزرنیم/شناسه را درست بفرستید.";
                break;
            case 'error_lock_type':
                $t = "❌ فقط کانال یا گروه قابل قبول است.";
                break;
            case 'error_lock_input':
                $t = "❌ یک پست فوروارد شده از کانال، @یوزرنیم، لینک t.me/یوزرنیم یا شناسه عددی (مثل -100123…) بفرستید.";
                break;
            case 'error_lock_link':
                $t = "❌ لینک دعوت معتبر نیست. مثال: https://t.me/+AbCdEf123456";
                break;
            case 'error_lock_autolink':
                $t = "❌ ساخت لینک انجام نشد: " . htmlspecialchars((string) $data) . "\n(ربات باید ادمین باشد و دسترسی «دعوت کاربران» داشته باشد)";
                break;
            case 'ch_lock_private':
                $t = "🔒 «" . escapeHtml($data) . "» عمومی نیست (یوزرنیم ندارد)، پس دکمه عضویت به لینک دعوت نیاز دارد.

• دکمه «ساخت خودکار لینک» را بزنید، یا
• لینک دعوت را خودتان بفرستید (https://t.me/+...).";
                break;
            case 'ch_lock_link_confirm':
                $t = "🔗 لینک عضویت «" . escapeHtml($data[0]) . "»:
{$data[1]}

همین لینک ذخیره شود؟";
                break;
            case 'ch_lock_pick':
                $t = "👥 یکی از گروه‌های ثبت‌شده را انتخاب کنید:";
                break;
            case 'channels_panel':
                $t = "📋 <b>تنظیمات کانال‌ها</b>";
                $t .= "\nبرای ویرایش یا حذف از دکمه‌های زیر استفاده کنید.";
                $t .= "\n علامت ✅ به معنی تنظیم کانال و علامت ❌ به معنی تنظیم نبودن کانال می‌باشد.";
                break;

            case 'ch_lock_panel':
                $la = $data ?: [];
                if (empty($la)) {
                    $t = "🔒 <b>کانال‌ها و گروه‌های جوین اجباری</b>\n\nهیچ موردی تنظیم نشده.\nبرای افزودن، دکمه ➕ را بزنید.";
                } else {
                    $lock_info = lock_info();
                    $t = "🔒 <b>کانال‌ها و گروه‌های جوین اجباری</b>\n\n";
                    foreach ($la as $i => $u) {
                        $t .= ($i + 1) . ". " . escapeHtml(lock_label((string) $u, $lock_info)) . "\n";
                    }
                    $t .= "\nبرای حذف هر مورد روی ❌ بزنید.";
                }
                break;

            case 'ch_set_prompt':
                $ck = $data;
                $labels = [
                    'channel_main'            => '📢 کانال اصلی',
                    'channel_transaction'     => '💰 تراکنشات',
                    'channel_payment_offline' => '💳 کارت به کارت',
                    'channel_ads'             => '📢 تبلیغاتی',
                    'channel_order_api'       => '🛍 سفارشات API',
                    'channel_order_noapi'     => '🛍 سفارشات دستی',
                    'channel_support'         => '💬 پشتیبانی',
                    'channel_kyc'             => '🔐 احراز هویت',
                    'channel_gift_transaction' => '💸 برداشت هدیه',
                    'channel_errors'          => '❌ خطاها',
                ];
                $cl = $labels[$ck] ?? $ck;
                $cv = get_option($ck, 0);
                $cv_str = ($cv && $cv != '0') ? "\nمقدار فعلی: <code>{$cv}</code>\n" : '';
                if ($ck === 'channel_main') {
                    $t = "✏️ <b>ویرایش {$cl}</b>{$cv_str}\n@یوزرنیم کانال را ارسال کنید یا یک پست از کانال فوروارد کنید.";
                } else {
                    $t = "✏️ <b>ویرایش {$cl}</b>{$cv_str}\nیک پست از کانال مورد نظر فوروارد کنید.\n(ربات باید ادمین کانال باشد)\n\nیا آیدی عددی کانال را مستقیم ارسال کنید.\n\n👥 برای گروه: ربات را خودتان به گروه اضافه کنید و بخش را از «گروه‌ها» وصل کنید.";
                }
                break;

            case 'ch_lock_add_prompt':
                $t = "➕ <b>افزودن کانال یا گروه به جوین اجباری</b>

📢 <b>کانال:</b> ابتدا ربات را ادمین کانال کنید، بعد یکی از این‌ها را بفرستید:
• @یوزرنیم یا لینک t.me/یوزرنیم (کانال عمومی)
• یک پست فوروارد شده از کانال
• شناسه عددی (مثل -100123…)

👥 <b>گروه:</b> ربات را خودتان به گروه اضافه و ادمین کنید، بعد دکمه «انتخاب از گروه‌های ثبت‌شده» را بزنید (یا @یوزرنیم/شناسه‌ی گروه را بفرستید). فوروارد پیام لازم نیست.

🔒 کانال یا گروه خصوصی: بعد از ثبت، لینک دعوت را ربات می‌سازد یا خودتان می‌فرستید.";
                break;

            case 'ch_saved':
                $t = "✅ ذخیره شد.";
                break;

            case 'ch_deleted':
                $t = "🗑 حذف شد.";
                break;
            case 'products_1':
                $t = "🛍 انتخاب کنید:";
                break;
            case 'payments_1':
                $t = "💳 انتخاب کنید:";
                break;
            case 'referral_1':
                $t = "👥 انتخاب کنید:";
                break;
            case 'settings_1':
                $t = "⚙️ انتخاب کنید:";
                break;
            case 'text_1':
                $t = "📝 انتخاب کنید:";
                break;
            case 'apis_1':
                $t = "🔗 انتخاب کنید:";
                break;
            case 'sms_panel_1':
                $t = "📱 انتخاب کنید:

این ربات با سایت farazsms همخوانی دارد.
در صورتی که نیاز به اتصال به پنل دیگری دارید، با پشتیبانی ارتباط برقرار کنید.";
                break;
            case 'list_admin':
                $result = $data['0'];
                $is_admin = $data['1'];
                $t = "🏷 لیست ادمین‌ها 👇
";
                foreach ($result as $id => $name) {
                    if ($is_admin) {
                        $tt = ($id == admins[0]) ?  null : " | /ac_$id";
                        $t .= "<code>$id</code> | <a href ='tg://user?id=$id'>$name</a>$tt\n";
                    } else {
                        $t .= "<a href ='tg://user?id=$id'>$name</a>\n";
                    }
                }
                $t .= "\n------------------\n";
                break;
            case 'chtiket_1':
                $t = "🔢 تعداد فعلی: {$data}
برای تغییر، عدد مورد نظر خود را ارسال کنید.
هر تعداد عددی که بزنید، هر کاربر مجاز به ارسال همان تعداد پشت هم پیام است و در صورت رسیدن به حد، دیگر امکان ارسال پیام نمی‌باشد.";
                break;
            case 'chnumber_1':
                $t = "🔢 تعداد اعشار
این تنظیم مشخص می‌کند مبلغ‌ها در پیام‌های ربات معمولاً با چند رقم بعد از ممیز نمایش داده شوند.

تعداد فعلی: {$data}
برای تغییر، عددی از ۰ تا ۱۰ بفرستید.";
                break;
            case 'invoice_round_info':
                [$on, $step, $examples] = $data;
                $step = nformat($step);
                $t = "🧮 رند کردن فاکتور
وضعیت: " . ($on ? '✅ روشن' : '❌ خاموش') . "
مضرب رند: {$step} تومان

مبلغ نهایی هر فاکتور همیشه به بالا و به نزدیک‌ترین مضرب این عدد رند می‌شود.";
                if ($examples) {
                    $t .= "\n\n🎲 مثال‌ها (عددهای تصادفی" . ($on ? '' : '، بعد از روشن کردن') . "):";
                    foreach ($examples as $e) {
                        $t .= "\n• " . nformat($e['amount'], 2) . " ← " . nformat($e['total'], 2) . ($e['diff'] > 0 ? " (+" . nformat($e['diff'], 2) . ")" : " (بدون تغییر)");
                    }
                } else {
                    $t .= "\n\nبعد از تعیین مضرب، اینجا چند مثال می‌بینید.";
                }
                break;
            case 'invoice_round_no_step':
                $t = "❌ ابتدا مضرب رند را تعیین کنید.";
                break;
            case 'chround_1':
                $t = "✏️ مضرب رند را به تومان بفرستید.
عدد 0 یعنی خاموش.

🔢 مقدار فعلی: {$data}";
                break;
            case 'ok_settings_edit':
                $t = "✅ $data ثبت شد.";
                break;
            case 'send_int':
                $t = "✉️ متن خود را ارسال کنید:";
                break;
            case 'chspam_1':
                $t = "🚫 انتخاب کنید:";
                break;
            case 'admin_1':
                $t = "🔍 آیدی عددی شخص مورد نظر را بفرستید:";
                break;
            case 'ptid_ref':
                $t = "🔄 پترن فعلی:
<code>{$data}</code>
برای تغییر، کد پترن جدید را ارسال کنید.

در متن پترن حتماً کلمه %code% استفاده نمایید.";
                break;
            case 'ptid_payment':
                $t = "🔄 پترن فعلی:
<code>{$data}</code>
برای تغییر، کد پترن جدید را ارسال کنید.

در متن پترن حتماً کلمه %code% استفاده نمایید.";
                break;
            case 'sms_credit':
                $t = "💰 موجودی پنل پیامک: <b>" . number_format((float) $data) . "</b> ریال";
                break;
            case 'sms_credit_error':
                $t = "❌ دریافت موجودی پنل پیامک ناموفق بود.

خطا: <code>" . htmlspecialchars((string) $data) . "</code>
نام کاربری و رمز پنل را بررسی کنید.";
                break;
            case 'user_sms':
                $t = "📱 نام کاربری فعلی:
<code>{$data}</code>
برای تغییر، نام کاربری جدید را ارسال کنید:";
                break;
            case 'pas_sms':
                $t = "🔑 رمز فعلی:
<code>{$data}</code>
برای تغییر، رمز جدید را ارسال کنید:";
                break;
            case 'from_number':
                $t = "📞 شماره فعلی:
<code>{$data}</code>
برای تغییر، شماره را ارسال کنید:";
                break;
            case 's_spam':
                $t = "⏰ فاصلهٔ فعلی: {$data} ثانیه
این مقدار حداقل فاصلهٔ مجاز بین دو پیام یا کلیک کاربر است. اگر کاربر زودتر اقدام کند، محدودیت موقت اسپم فعال می‌شود.
عدد جدید را به ثانیه ارسال کنید.";
                break;
            case 's_block':
                $t = "⏳ زمان فعلی مسدودی: {$data} ثانیه
وقتی کاربر سریع‌تر از فاصلهٔ مجاز پیام بفرستد یا دکمه بزند، ربات تا پایان این مدت به درخواست‌های او پاسخ نمی‌دهد.
عدد جدید را به ثانیه ارسال کنید.";
                break;
            case 'add_api_1':
                $t = "🔗 لطفاً نام مورد نظر خود را برای وب سرویس به انگلیسی وارد کنید.
برای مثال: Name Company";
                break;
            case 'add_api_2':
                $t = "❓ آیا URL مورد نظر از وب سرویس v1/v2 پشتیبانی می‌کند؟";
                break;
            case 'add_api_3':
                $t = "🌐 آدرس وب سرویس مورد نظر را ارسال کنید. برای مثال:
https://site.com/api/v1";
                break;
            case 'add_api_4':
                $t = "🔑 رمز وب سرویس را وارد کنید:";
                break;
            case 'ok_add_api':
                $t = "✅ وب سرویس با موفقیت اضافه شد.";
                break;
            case 'add_api_error_1':
                $t = "❌ لطفاً نام کوتاه‌تری وارد کنید.";
                break;
            case 'add_api_error_2':
                $t = "❌ لطفاً نام دیگری وارد کنید.";
                break;
            case 'add_api_error_3':
                $t = "❌ یک وب سرویس به این اسم وجود دارد.";
                break;
            case 'add_api_error_4':
                $t = "❌ لطفاً متن انگلیسی وارد کنید.";
                break;
            case 'edit_api_error_1':
                $t = "❌ آدرس ارسالی اشتباه است.";
                break;
            case 'edit_api_error_2':
                $t = "❌ آدرس ارسالی با آدرس قبلی یکسان است.";
                break;
            case 'edit_api_error_3':
                $t = "❌ رمز ارسالی اشتباه می‌باشد.";
                break;
            case 'edit_api_error_4':
                $t = "❌ رمز ارسالی با رمز قبلی یکسان است.";
                break;
            case 'error_add_api':
                $t = "❌ وب سرویس نامعتبر است.";
                break;
            case 'balance_api':
                $date = jdate('Y/m/d - H:i:s');
                $t = "💰 موجودی وب سرویس:
📅 $date
جداکننده ',' برای خواندن راحت‌تر عدد و '.' جدا کننده اعشار می‌باشد.";
                break;
            case 'status_api':
                $t = "🔄 انتخاب کنید:
با انتخاب دکمه‌های ردیف، وضعیت وب سرویس خاموش و یا روشن می‌شود.
با انتخاب دکمه‌های ردیف چندگانه، امکان بررسی سفارشات چندگانه را می‌دهید (فقط وب سرویس‌های اسمارت پشتیبانی می‌کند).
روشن: ✅ | خاموش: ❌";
                break;
            case 'not_found_api':
                $t = "❌ هیچ وب سرویسی ثبت نشده است.";
                break;
            case 'not_found_order':
                $t = "❌ سفارش با شناسه {$data} یافت نشد.";
                break;
            case 'error_text_admin_home':
                $t = "❌ دستور شما ناشناخته است، لطفا از منوی ربات استفاده کنید.";
                break;
            case 'edit_api':
                $t = "🔄 وب سرویس مورد نظر خود را برای ویرایش انتخاب کنید:";
                break;
            case 'edit_api_info':
                $info = $data['0'];
                $date = ($data['1']) ? jdate('Y/m/d H:i:s') : null;
                $smart = ($info['smart_panel']) ? 'اسمارت پنل' : 'متفرقه';
                $currency = product_cost_currencies()[supplier_price_currency((int) $info['id'])] ?? $key_admin['supplier_currency_unset'];
                $info['api_key'] = type_text($info['api_key'], 's');
                $t = "ℹ️ اطلاعات فعلی:
اسم: " . escapeHtml(api_display_name($info['name'])) . "
آدرس: {$info['api_url']}
رمز دسترسی: {$info['api_key']}
نوع وب سرویس: {$smart}
واحد قیمت‌های وب‌سرویس: {$currency}
بخش مورد نظر را انتخاب کنید
$date";
                break;
            case 'edit_api_1':
                $t = "🔄 انتخاب کنید:";
                break;
            case 'new_name_api_name':
                $t = "🔤 نام جدید خود را وارد کنید:";
                break;
            case 'new_url_api_name':
                $t = "🌐 آدرس جدید خود را وارد کنید:";
                break;
            case 'new_key_api_name':
                $t = "🔑 رمز جدید خود را وارد کنید:";
                break;
            case 'delete_api_1':
                $t = "❌ برای حذف، روی دکمه تایید کلیک کنید.
توجه کنید که این عملیات غیرقابل بازگشت است.";
                break;
            case 'edit_api_ok':
                $t = "✅ با موفقیت تغییر کرد.";
                break;
            case 'delete_api_orders':
                $count = nformat($data, 0);
                $t = "این وب‌سرویس {$count} سفارش تعیین‌تکلیف‌نشده دارد. وضعیت آن‌ها را انتخاب کنید.

سابقهٔ سفارش‌ها حفظ می‌شود. در گزینهٔ «لغو با برگشت وجه»، مبلغ به کیف پول مشتری برمی‌گردد. تغییر وضعیت اینجا در ربات اعمال می‌شود.";
                break;
            case 'delete_api_products':
                $t = 'پیش از حذف وب‌سرویس، مشخص کنید با محصولات مرتبط چه شود.';
                break;
            case 'delete_api_busy':
                $t = 'پردازش سفارش‌ها در حال اجراست. کمی بعد دوباره همین دکمه را بزنید.';
                break;
            case 'delete_api_failed':
                $t = 'حذف وب‌سرویس انجام نشد. دوباره تلاش کنید.';
                break;
            case 'delete_api_ok':
                $t = '✅ وب‌سرویس حذف شد.';
                if ($data > 0) {
                    $t .= "\nوضعیت " . nformat($data, 0) . " سفارش به‌روزرسانی شد. سابقهٔ سفارش‌ها حفظ شد.";
                }
                break;
            case 'edit_api_setting_1':
                $t = "🔄 انتخاب کنید:
مقادیر فعلی:
تعداد سفارش بررسی: {$data['0']}
تعداد سفارش بررسی چندگانه: {$data['1']}
مدت زمان نامشخص شدن سفارش: {$data['2']} روز";
                break;
            case 'edit_api_setting_2':
                $t = "🔢 مقدار جدید را برای $data وارد کنید:";
                break;
            case 'edit_api_setting_unknown':
                $t = "📅 مقدار فعلی: {$data} روز
این مدت مشخص می‌کند سفارش معلق یا در حال پردازش چه زمانی برای بررسی دستی علامت بخورد. زمان از ثبت سفارش، ارسال به وب‌سرویس یا آخرین درخواست بررسی دوباره، هرکدام جدیدتر باشد، حساب می‌شود.
تعداد روز را وارد کنید.";
                break;
            case 'edit_api_setting_ok':
                $t = "✅ انجام شد.
مقادیر فعلی:
تعداد سفارش بررسی: {$data['0']}
تعداد سفارش بررسی چندگانه: {$data['1']}
مدت زمان نامشخص شدن سفارش: {$data['2']} روز";
                break;
            case 'payment_status':
                $t = "💳 درگاه مورد نظر خود را انتخاب کنید:";
                break;
            case 'add_payment_1':
                $t = "💳 لطفاً نام فارسی درگاه مورد نظر خود را ارسال کنید:";
                break;
            case 'add_payment_2':
                $t = "📂 فایل درگاه باید از قبل روی سرور بارگذاری شده باشد.
لطفاً درگاه را از بین دکمه‌های زیر انتخاب کنید:";
                break;
            case 'add_payment_3':
                $t = "🔑 لطفاً کد درگاه (مرچنت) مورد نظر خود را ارسال کنید:";
                break;
            case 'add_payment_ok':
                $t = "✅ با موفقیت اضافه شد.";
                break;
            case 'error_add_payment_1':
                $t = "❌ لطفاً نام کوتاه‌تری وارد کنید.";
                break;
            case 'error_add_payment_2':
                $t = "❌ درگاهی با اسم $data ثبت شده است.";
                break;
            case 'error_add_payment_3':
                $t = "❌ این درگاه قبلاً ثبت شده است.";
                break;
            case 'error_add_payment_4':
                $t = "❌ با عرض پوزش مشکلی پیش آمده است. مجدداً تلاش کنید.";
                break;
            case 'error_edit_payment_1':
                $t = "❌ هیچ درگاهی با اسم $data ثبت نشده است.";
                break;
            case 'error_edit_payment_2':
                $t = "❌ لطفاً نام کوتاه‌تری وارد کنید.";
                break;
            case 'error_edit_payment_3':
                $t = "❌ یک درگاه به این اسم وجود دارد.";
                break;
            case 'error_edit_payment_4':
                $t = "❌ لطفاً یک عدد معتبر (بزرگتر یا مساوی صفر) وارد کنید.";
                break;
            case 'not_user':
                $t = "❌ کاربر ارسالی در ربات عضو نمی‌باشد.";
                break;
            case 'access_admin':
                $t = "🔐 دسترسی‌های مدیر\n\nمدیر می‌تواند اعلان‌های مجاز را از «تنظیمات من» روشن یا خاموش کند.";
                break;
            case 'not_access':
                $t = "❌ دسترسی ندارید.";
                break;
            case 'add_admin':
                $t = "✅ $data به لیست مدیران اضافه شد.";
                break;
            case 'add_admin_ok':
                $t = "✅ اکانت شما مدیر ربات شد.";
                break;
            case 'has_admin':
                $t = "✅ این شناسه ادمین ربات می‌باشد.";
                break;
            case 'hasn_admin':
                $t = "❌ این شناسه ادمین ربات نیست.";
                break;
            case 'delete_admin':
                $t = "✅ $data از لیست مدیران حذف شد.";
                break;
            case 'delete_admin_ok':
                $t = "❌ شما از مدیریت ربات عزل شدید.";
                break;
            case 'not_payment':
                $t = "❌ هیچ درگاهی ثبت نشده است.";
                break;
            case 'self_settings':
                $t = "⚙️ تنظیمات من";
                if (!$data) {
                    $t .= "\nاعلان قابل تنظیمی ندارید.";
                }
                break;
            case 'admin_access_busy':
                $t = "⏳ دوباره تلاش کنید.";
                break;
            case 'online_status':
                $t = "✅ روشن شد.";
                break;
            case 'offline_status':
                $t = "❌ خاموش شد.";
                break;
            case 'update_status':
                $t = "🔄 آپدیت شد.";
                break;
            case 'edit_payment':
                $t = "💳 درگاه مورد نظر خود را برای ویرایش انتخاب کنید:";
                break;
            case 'edit_payment_1':
                $payment = $data;
                $name = $payment['name'];
                $code = type_text($payment['code'], 's');
                $file = $payment['file'];
                $status = off($payment['status']);
                $ip = off($payment['ip']);
                $type = $payment['type'];
                $payment_data = json_decode($payment['data'], true);
                $percent_fee_show = nformat($payment_data['percent_fee'] ?? 0, 10);
                $max_fee_show = nformat($payment_data['max_fee'] ?? 0, 10);
                $t = "ℹ️ اطلاعات فعلی:
وضعیت درگاه: {$status}
اسم: {$name}
کارمزد درگاه : {$percent_fee_show}%
حداکثر کارمزد: {$max_fee_show} تومان
کد درگاه:
{$code}
فایل درگاه: {$file}
محدودیت IP: {$ip}
نوع درگاه : {$type}

بخش مورد نظر را انتخاب کنید";
                break;
            case 'edit_payment_2':
                $t = "🔤 نام جدید خود را وارد کنید:";
                break;
            case 'edit_payment_3':
                $t = "🔑 کد جدید خود را وارد کنید:";
                break;
            case 'edit_payment_4':
                $t = "❌ برای حذف، روی دکمه تایید کلیک کنید.
توجه کنید که این عملیات غیرقابل بازگشت است.
فایل درگاه در این مرحله پاک نمی‌شود.";
                break;
            case 'ok_payment_edit':
                $t = "✅ با موفقیت تغییر کرد.";
                break;
            case 'ok_payment_delete':
                $t = "✅ با موفقیت حذف شد.";
                break;
            case 'payment_edit_setting':
                $t = "⚙️ انتخاب کنید:";
                break;
            case 'type_payment':
                $t = "💳 نوع درگاه پرداخت را انتخاب کنید:";
                break;
            case 'percent_fee_payment':
                $t = "مقدار درصد کارمزد را به صورت عددی وارد کنید.\nدرصورت وارد کردن صفر، کارمزدی دریافت نمی‌شود.\n\n💸 برای مثال:\nاگر می‌خواهید 5% کارمزد دریافت کنید، عدد 5 را وارد کنید.\nاگر می‌خواهید 0.5% کارمزد دریافت کنید، عدد 0.5 را وارد کنید.";
                break;
            case 'max_fee_payment':
                $t = "💸 مقدار حداکثر کارمزد را به تومان وارد کنید:\nاگر صفر وارد کنید، محدودیتی وجود ندارد.\n\nحداکثر کارمزد یعنی اگر مبلغ کارمزد بیشتر از این عدد شود، فقط همین مقدار به عنوان کارمزد حساب می‌شود و بیشتر از آن دریافت نمی‌شود.";
                break;
            case 'payment_discount':
                $t = "💸 انتخاب کنید:";
                break;
            case 'payment_edit_setting_2':
                [$value, $setting] = $data;
                $is_stars = in_array($setting, ['min_starz_deposit', 'max_starz_deposit'], true);
                $value = $is_stars ? nformat($value, 0) : nformat($value, 4);
                $unit = match ($setting) {
                    'min_starz_deposit', 'max_starz_deposit' => 'استارز',
                    'starz_rate_usd' => 'دلار',
                    default => 'تومان',
                };
                $t = "🔢 عدد فعلی: {$value}
مقدار جدید را به {$unit} وارد کنید:";
                break;
            case 'kyc_media':
                $t = "نوع مدرک مورد نیاز برای بخش احراز هویت رو انتخاب کنید";
                break;
            case 'ok_payment_edit_setting':
                $t = "✅ انجام شد.";
                break;
            case 'rate_panel_1':
                $usd_rate_raw  = (float)($data[0] ?? 0);
                $usd_auto      = (int)($data[1] ?? 0);
                $interval      = (int)($data[2] ?? 60);
                $last          = ((int)($data[3] ?? 0)) > 0 ? jdate('Y/m/d H:i', $data[3]) : 'هرگز';
                $auto_starz    = (int)($data[5] ?? 0);
                $starz_usd_raw = (float)($data[6] ?? 0);

                $usd_rate   = nformat($usd_rate_raw, 4, '.', ',');
                $starz_rate = nformat($data[4] ?? 0, 4);
                $starz_usd  = nformat($starz_usd_raw, 8, '.', ',');

                $usd_mode_txt   = $usd_auto ? "🤖 خودکار (هر {$interval} دقیقه)" : "✍️ دستی";
                $starz_mode_txt = $auto_starz ? "🤖 خودکار (بر اساس نرخ دلار)" : "✍️ دستی";

                $starz_conv_line = "";
                if ($auto_starz && $usd_rate_raw > 0) {
                    $starz_converted = nformat(num_calc($starz_usd_raw) * num_calc($usd_rate_raw), 4, '.', ',');
                    $starz_conv_line = "\n💱 تبدیل‌شده: {$starz_usd} دلار × {$usd_rate} = {$starz_converted} تومان";
                }

                $t = "💱 تنظیمات نرخ دلار و استارز

💵 قیمت دلار: {$usd_rate} تومان
🔄 دریافت: {$usd_mode_txt}
📅 آخرین بروزرسانی: {$last}
━━━━━━━━━━━━━
⭐️ قیمت استارز: {$starz_rate} تومان
🔄 محاسبه: {$starz_mode_txt}
💱 هر استارز: {$starz_usd} دلار{$starz_conv_line}

👇 برای تغییر، روی دکمه‌ها بزنید:";
                break;
            case 'rate_ask_usd':
                $t = "💵 قیمت دلار را به تومان وارد کنید:\n\nمقدار فعلی: {$data} تومان";
                break;
            case 'rate_ask_starz':
                $t = "⭐️ قیمت هر عدد استارز را به تومان وارد کنید:\n\nمقدار فعلی: {$data} تومان";
                break;
            case 'rate_ask_starz_usd':
                $t = "💱 قیمت هر عدد استارز را به دلار وارد کنید:\n\nمقدار فعلی: {$data} دلار";
                break;
            case 'rate_ask_interval':
                $t = "⏱ بازه بروزرسانی خودکار نرخ دلار را به دقیقه وارد کنید:\n(بین ۵ تا ۱۴۴۰ دقیقه)\n\nمقدار فعلی: {$data} دقیقه";
                break;
            case 'ch_detail_text':
                $ch_key = $data[0];
                $val    = $data[1];
                $name = $data[2];
                $ch_info = [
                    'channel_main'             => ['label' => '📢 کانال اصلی',        'desc' => 'پیام‌های موفقیت سفارش و اطلاعات عمومی در این کانال ارسال می‌شود.'],
                    'channel_transaction'      => ['label' => '💰 تراکنشات',           'desc' => 'تراکنش‌های مالی کاربران (شارژ، خرید) در این کانال ثبت می‌شود.'],
                    'channel_payment_offline'  => ['label' => '💳 کارت به کارت',       'desc' => 'درخواست‌های پرداخت کارت‌به‌کارت در این کانال ارسال می‌شود.'],
                    'channel_ads'              => ['label' => '📢 تبلیغاتی',           'desc' => 'پیام موفقیت خرید با تبلیغاتی به این کانال ارسال می‌شود.'],
                    'channel_order_api'        => ['label' => '🛍 سفارشات API',        'desc' => 'سفارشاتی که از طریق وب‌سرویس ثبت می‌شوند در این کانال نمایش داده می‌شوند.'],
                    'channel_order_noapi'      => ['label' => '🛍 سفارشات دستی',      'desc' => 'سفارشاتی که به‌صورت دستی (بدون وب‌سرویس) ثبت می‌شوند اینجا نمایش داده می‌شوند.'],
                    'channel_support'          => ['label' => '💬 پشتیبانی',           'desc' => 'تیکت‌های پشتیبانی کاربران در این کانال یا گروه ارسال می‌شود. در گروه، ادمین با Reply روی تیکت پاسخ می‌دهد.'],
                    'channel_kyc'              => ['label' => '🔐 احراز هویت',         'desc' => 'درخواست‌های احراز هویت کاربران (تصویر کارت) اینجا ارسال می‌شود.'],
                    'channel_gift_transaction' => ['label' => '💸 برداشت هدیه',        'desc' => 'درخواست‌های برداشت از کیف پول هدیه در این کانال ثبت می‌شوند.'],
                    'channel_errors'           => ['label' => '‼️ خطاها',             'desc' => 'خطاهای سیستمی و خطاهای ثبت سفارش در این کانال لاگ می‌شوند.'],
                ];
                $info    = $ch_info[$ch_key] ?? ['label' => $ch_key, 'desc' => ''];
                if (!$val || $val == '0') {
                    $current = '❌ تنظیم نشده';
                } elseif (preg_match('/^(-?\d+):(\d+)$/', (string) $val, $tm)) {
                    $current = "گروه <code>{$tm[1]}</code> — تاپیک {$tm[2]}";
                } else {
                    $current = is_numeric($val) ? "آیدی عددی: <code>{$val}</code>" : "@{$val}";
                }
                $t = "📌 {$info['label']}

ℹ️ {$info['desc']}
🪧 {$name}

📍 وضعیت فعلی: {$current}";
                break;
            case 'error_channel_3':
                $t = "❌ ربات ادمین این کانال نیست. ابتدا ربات را ادمین کانال کنید و دوباره یک پست از کانال فوروارد کنید.";
                break;
            case 'error_channel_4':
                $t = "❌ یک پست از کانال فوروارد کنید یا شناسه عددی کانال را بفرستید (مثل -100123…).";
                break;
            case 'error_channel_main':
                $t = "❌ فقط کانال قبول می‌شود: @یوزرنیم یک کانال عمومی را بفرستید یا یک پست از کانال فوروارد کنید.";
                break;
            case 'error_lock_admin_channel':
                $t = "❌ ربات ادمین این کانال نیست. ربات را ادمین کانال کنید و همان @یوزرنیم، لینک یا شناسه را دوباره بفرستید (فوروارد پست هم کار می‌کند).";
                break;
            case 'error_lock_admin_group':
                $t = "❌ ربات ادمین این گروه نیست. ربات را ادمین گروه کنید و دوباره آن را از «انتخاب از گروه‌های ثبت‌شده» انتخاب کنید یا @یوزرنیم/شناسه‌ی گروه را بفرستید. فوروارد پیام لازم نیست.";
                break;
            case 'edit_text_1':
                global $key_admin;
                $t = "✏️ متن جدید «{$data}» را ارسال کنید:

{$key_admin['html_input_help']}";
                break;
            case 'ok_edit_text':
                $t = "✅ متن بالا برای «{$data}» ثبت شد.";
                break;
            case 'current_text':
                $t = $data === null ? "📄 متن فعلی: ثبت نشده" : "📄 متن فعلی:\n\n{$data}";
                break;
            case 'html_error':
                $reason = escapeHtml((string) $data);
                $t = "❌ تلگرام نتوانست این متن را نمایش دهد، برای همین ذخیره نشد." . ($reason !== '' ? "\n\nخطای تلگرام: <code>{$reason}</code>" : '') . "

معمولاً یک تگ HTML بسته نشده یا اشتباه نوشته شده است. متن را اصلاح کنید و دوباره بفرستید.";
                break;
            case 'error_text_1':
                $t = "❌ دستور ناشناخته.";
                break;
            case 'edit_gift_1':
                global $key_admin;
                $t = "✏️ متن جدید توضیحات بنر را ارسال کنید:

{$key_admin['html_input_help']}";
                break;
            case 'baner_tx_long':
                $t = "❌ متن بنر زیر عکس فرستاده می‌شود و تلگرام برای آن محدودیت دارد؛ حداکثر ۹۵۰ کاراکتر بفرستید (لینک دعوت بعد از آن اضافه می‌شود).";
                break;
            case 'edit_gift_2':
                $t = "🎁 بنر فعلی برای تغییر، بنر مورد نظر خود را ارسال نمایید:";
                break;
            case 'edit_gift_3':
                $t = "🎁 مقدار فعلی:
{$data}
مقدار جدید را ارسال کنید:";
                break;
            case 'edit_gift_max':
                [$label, $max] = $data;
                $t = "{$label}
مقدار فعلی: " . ($max > 0 ? nformat($max, 10) . ' تومان' : 'بدون سقف') . "

سقف پورسانت هر تراکنش را به تومان بفرستید. عدد ۰ یعنی بدون سقف.";
                break;
            case 'ok_edit_gift':
                $t = "✅ انجام شد.";
                break;
            case 'error_referral_1':
                $t = "❌ دستور ناشناخته.";
                break;
            case 'cr_code_1':
                $t = "🔤 کد را وارد کنید یا «ساخت کد رندوم» را بزنید.
نمونهٔ کد دستی: <code>code_7</code> یا <code>nowroz</code>.";
                break;
            case 'random_discount_code_failed':
                $t = '❌ ساخت کد رندوم انجام نشد. دوباره امتحان کنید.';
                break;
            case 'order_code_save_failed':
                $t = '❌ ذخیرهٔ کد انجام نشد. دوباره تأیید کنید.';
                break;
            case 'edit_code_1':
                $t = "🔄 کد مورد نظر خود را برای ویرایش انتخاب کنید:";
                break;
            case 'edit_code_error_1':
                $t = "❌ هیچ کدی ثبت نشده است.";
                break;
            case 'edit_code_error_2':
                $t = "❌ این کد از قبل وجود دارد.";
                break;
            case 'edit_code_error_3':
                $t = "❌ متن دیگری وارد کنید.";
                break;
            case 'edit_code_error_4':
                $t = "❌ فقط عدد ارسال کنید.";
                break;
            case 'edit_code_error_5':
                $t = "❌ فقط عدد ارسال کنید.";
                break;
            case 'edit_code_error_6':
                $t = "❌ موارد را در سه خط وارد کنید.";
                break;
            case 'edit_code_error_7':
                $t = "❌ فقط عدد ارسال کنید.";
                break;
            case 'edit_code_error_8':
                $t = "❌ فقط عدد ارسال کنید.";
                break;
            case 'edit_code_error_9':
                $t = "❌ موارد را در دو خط وارد کنید.";
                break;
            case 'edit_code_error_10':
                $t = "❌ وجود ندارد.";
                break;
            case 'cr_code_2':
                $t = "🔄 لطفاً نوع کد خود را انتخاب کنید:

نوع درصدی به میزان درصد وارد شده به مبلغ پرداختی شخص اضافه شده و به کیف پول شخص وارد می‌شود.
نوع کد شارژ به میزان مبلغ وارد شده به حساب شخص وارد می‌شود.
نوع کد تخفیف خرید را کاربر در پیش‌نمایش آخر سفارش وارد می‌کند و از قیمت نهایی فاکتور کم می‌شود.";
                if (is_string($data) && $data !== '') {
                    $t = 'کد انتخاب‌شده: <code>' . escapeHtml($data) . "</code>\n\n" . $t;
                }
                break;
            case 'order_code_targets':
                $t = $data === 'product' ? '📦 محصول موردنظر را انتخاب کنید.' : '📂 دسته‌بندی موردنظر را انتخاب کنید. کد روی محصولات زیردسته‌های آن هم معتبر است.';
                break;
            case 'order_code_no_targets':
                $t = $data === 'product' ? '❌ محصولی برای انتخاب وجود ندارد.' : '❌ دسته‌بندی‌ای برای انتخاب وجود ندارد.';
                break;
            case 'order_code_target_missing':
                $t = '❌ این مورد دیگر وجود ندارد.';
                break;
            # steps of making a purchase code; $data = [field, mode] or just the field
            case 'cr_order':
                [$field, $mode] = is_array($data) ? $data : [$data, null];
                $now = jdate('Y/m/d H:i', time(), '', 'Asia/Tehran', 'en');
                $date_help = "\n\nفرمت تاریخ: <code>{$now}</code>\nساعت اختیاری است.";
                switch ($field) {
                    case 'scope':
                        $t = '🛒 این کد تخفیف برای کدام محصولات معتبر باشد؟';
                        break;
                    case 'mode':
                        $t = "🛒 نوع تخفیف را انتخاب کنید:

درصدی: درصدی از قیمت فاکتور کم می‌شود (با سقف دلخواه).
مبلغ ثابت: مبلغ مشخصی به تومان از قیمت فاکتور کم می‌شود.";
                        break;
                    case 'amount':
                        $t = $mode == 'fix'
                            ? "💵 مبلغ تخفیف را به تومان وارد کنید:"
                            : "% درصد تخفیف را وارد کنید (بیشتر از 0 تا 100):";
                        break;
                    case 'max':
                        $t = "📊 حداکثر مبلغ تخفیف را به تومان وارد کنید:
اگر تخفیف درصدی از این مبلغ بیشتر شود، فقط همین مبلغ کم می‌شود.
عدد 0 یعنی بدون سقف.";
                        break;
                    case 'validity':
                        $t = "🗓 حالت اعتبار کد را انتخاب کنید.

همیشگی — بدون سقف تعداد کل و تاریخ پایان
تعدادی — تا تمام‌شدن تعداد استفاده
زمانی — در بازهٔ زمانی تعیین‌شده
تعدادی و زمانی — تا پایان بازه یا تمام‌شدن تعداد، هرکدام زودتر باشد";
                        break;
                    case 'count_limited':
                        $t = '🔢 تعداد کل استفاده‌های مجاز را به‌صورت عدد صحیح مثبت بفرستید.';
                        break;
                    case 'count_remaining':
                        $t = '🔢 تعداد استفاده‌های باقی‌مانده را به‌صورت عدد صحیح مثبت بفرستید.';
                        break;
                    case 'count':
                        $t = "🔢 کد در کل چند بار قابل استفاده باشد؟
عدد 0 یعنی بدون محدودیت تعداد.";
                        break;
                    case 'once':
                        $t = "👤 هر کاربر چند بار بتواند از این کد استفاده کند؟";
                        break;
                    case 'start':
                        $t = "⏱ زمان شروع کد را بفرستید یا «از همین الان» را بزنید.
بدون ساعت، از ابتدای همان روز (00:00) حساب می‌شود.{$date_help}";
                        break;
                    case 'end_required':
                        $t = "⌛️ تاریخ پایان اعتبار کد را بفرستید.
بدون ساعت، تا پایان همان روز (23:59) معتبر است.{$date_help}";
                        break;
                    case 'end':
                        $t = "⌛️ زمان پایان کد را بفرستید یا «بدون تاریخ پایان» را بزنید.
بدون ساعت، تا پایان همان روز (23:59) معتبر است.{$date_help}";
                        break;
                }
                break;
            case 'order_code_error':
                switch ($data) {
                    case 'count':
                        $t = '❌ تعداد استفاده باید یک عدد صحیح بین ۱ و ۲۱۴۷۴۸۳۶۴۷ باشد.';
                        break;
                    case 'save':
                        $t = '❌ ذخیرهٔ کد انجام نشد. وضعیت کد را در فهرست بررسی کنید.';
                        break;
                    case 'amount_percent':
                        $t = "❌ درصد باید عددی بیشتر از 0 تا 100 باشد.";
                        break;
                    case 'amount_fix':
                        $t = "❌ مبلغ باید عددی بیشتر از 0 باشد.";
                        break;
                    case 'date':
                        $t = "❌ تاریخ نامعتبر است. نمونه: <code>" . jdate('Y/m/d H:i', time(), '', 'Asia/Tehran', 'en') . "</code>";
                        break;
                    case 'end':
                        $t = "❌ زمان پایان باید بعد از زمان شروع و بعد از الان باشد.";
                        break;
                }
                break;
            case 'cr_code_3':
                $t = "🔢 لطفاً اطلاعات زیر را وارد کنید:
درصد (0 الی 100)
سقف کد (تومان)
تعداد قابل استفاده (نفر)
موارد را در سه خط وارد کنید.
منظور از سقف کد مقدار شارژی که در حداکثر پرداختی به کاربر داده می‌شود.";
                break;
            case 'cr_code_4':
                $t = "🔢 لطفاً اطلاعات زیر را وارد کنید:
مقدار کد (تومان)
تعداد قابل استفاده (نفر)
موارد را در دو خط وارد کنید.";
                break;
            case 'ok_add_discount_code':
                $t = "✅ با موفقیت اضافه شد.";
                break;
            case 'preview_discount_code':
            case 'edit_code_2':
                $info = $data;
                $preview = $tx === 'preview_discount_code';
                $code = '<code>' . escapeHtml((string) $info['code']) . '</code>';
                $decode = $preview ? $info['amount[JSON]'] : json_decode($info['amount'], true);
                $heading = $preview ? "👁 پیش‌نمایش کد\n\nکد: $code" : "🔄 کد: $code";
                $footer = $preview ? 'برای ذخیره «تأیید و ساخت کد» را بزنید.' : 'انتخاب کنید:';
                if ($info['type'] == 'order') {
                    $is_percent = ($decode['mode'] ?? 'percent') == 'percent';
                    $amount = ($is_percent ? nformat($decode['amount'], 10) : nformat($decode['amount'], 10)) . ($is_percent ? ' %' : " تومان");
                    $max = !$is_percent ? '—' : (($decode['max'] ?? 0) > 0 ? nformat($decode['max'], 10) . " تومان" : 'بدون سقف');
                    $scope = order_code_scope_label($decode ?: []);
                    $count = (int)$info['count'] < 0 ? 'نامحدود' : $info['count'];
                    $used = (int)($info['used'] ?? 0);
                    $once = $info['once'] ? 'یک بار' : 'بدون محدودیت';
                    $start = $info['start_date'] > 0 ? jdate('Y/m/d H:i', $info['start_date']) : 'از زمان ساخت';
                    $end = $info['end_date'] > 0 ? jdate('Y/m/d H:i', $info['end_date']) : 'بدون تاریخ پایان';
                    $timed = $info['start_date'] > 0 || $info['end_date'] > 0;
                    $validity_mode = (int) $info['count'] >= 0
                        ? ($timed ? 'count_time' : 'count')
                        : ($timed ? 'time' : 'permanent');
                    $validity = $GLOBALS['key_admin']['order_code_validities'][$validity_mode];
                    if ($preview) {
                        $state = 'پیش‌نویس';
                    } elseif ($info['start_date'] > 0 && time() < $info['start_date']) {
                        $state = '⏳ هنوز شروع نشده';
                    } elseif ($info['end_date'] > 0 && time() > $info['end_date']) {
                        $state = '⌛️ منقضی شده';
                    } elseif ((int)$info['count'] == 0) {
                        $state = '🔚 تمام شده';
                    } else {
                        $state = '✅ فعال';
                    }
                    $t = "$heading
نوع: کد تخفیف خرید ({$state})
محدوده: $scope
اعتبار: $validity
مقدار: $amount
سقف: $max
تعداد باقی‌مانده: $count
استفاده شده: $used بار
استفاده هر کاربر: $once
شروع: $start
پایان: $end
$footer";
                    break;
                }
                $percent = $info['type'] === 'percent';
                $type = $percent ? 'کد تخفیف درصدی شارژ' : 'کد شارژ';
                $max = nformat($decode['max'], 10) . " تومان";
                $amount = ($percent ? nformat($decode['amount'], 10) : nformat($decode['amount'], 10)) . ($percent ? ' ٪' : " تومان");
                $count = $info['count'];
                $t = "$heading
نوع: $type
مقدار: $amount
سقف: $max
تعداد قابل استفاده: $count
$footer";
                break;
            case 'edit_code_3':
                $t = "❌ آیا عملیات حذف کد تخفیف را تایید می‌کنید؟";
                break;
            case 'edit_code_4':
                $t = "🔢 لطفاً مقدار جدید را ارسال کنید:";
                break;
            case 'ok_edit_code':
                $t = "✅ انجام شد.";
                break;
            case 'cant_edit_code':
                $t = "❌ این عملیات برای این نوع کد قابل انجام نمی‌باشد.";
                break;
            case 'add_product_1':
                $t = "🛍 بخش مورد نظر خود را انتخاب کنید:";
                break;
            case 'type_of_delete':
                $t = "❌ بخش مورد نظر خود را برای حذف انتخاب کنید:";
                break;
            case 'product_status':
                $t = "🛍 بخش مورد نظر خود را انتخاب کنید:
با کلیک بر روی هر قسمت به پنل محصولات دسترسی پیدا می‌کنید.
با کلیک بر روی وضعیت هر محصول و یا دسته، آن را خاموش و یا روشن کنید.";
                break;
            case 'product_status_error_1':
                $t = "❌ محصولی یافت نشد.";
                break;
            case 'category_add_1':
                $t = "📂 نام دسته‌بندی را ارسال کنید:";
                break;
            case 'catalog_name_required':
                $t = 'نام محصول یا دسته‌بندی را وارد کنید. نام نمی‌تواند فقط از فاصله تشکیل شود.';
                break;
            case 'category_add_error_1':
                $t = "❌ دسته‌بندی با این اسم وجود دارد.";
                break;
            case 'category_add_error_2':
                $t = "❌ هیچ دسته‌بندی یافت نشد.";
                break;
            case 'category_add_error_3':
                $t = "❌ داخل این دسته‌بندی محصول وجود دارد و امکان افزودن زیر دسته نمی‌باشد.";
                break;
            case 'category_add_error_4':
                $t = "❌ دسته‌بندی با این اسم وجود ندارد.";
                break;
            case 'category_add_error_5':
                $t = "❌ هیچ دسته‌بندی یافت نشد.";
                break;
            case 'product_add_bot_key':
                $t = "🔘 از دکمه‌های ربات استفاده کنید:";
                break;
            case 'category_add_2':
                $t = "✅ این بخش ایجاد شد.
در صورتی نیاز به اضافه کردن دسته‌بندی دیگر، نام دسته را وارد کنید:";
                break;
            case 'sub_category_add_1':
                $t = "📂 دسته‌بندی مورد نظر خود را انتخاب کنید:";
                break;
            case 'sub_category_add_2':
                $t = "📂 نام این زیر دسته را وارد کنید:";
                break;
            case 'sub_category_add_3':
                $t = "✅ این بخش ایجاد شد.
در صورت نیاز به اضافه کردن زیر دسته دیگر در همین دسته‌بندی، نام آن را وارد کنید:";
                break;
            case 'product_add_1':
                $t = "📂 دسته‌بندی مورد نظر خود را انتخاب کنید:";
                break;
            case 'product_add_2':
                $t = "📂 دسته‌بندی مورد نظر خود را انتخاب کنید:";
                break;
            case 'product_add_3':
                $t = "🔗 وب سرویس مورد نظر برای این محصول را انتخاب کنید:";
                break;
            case 'product_add_4':
                $sale_example = '9000';
                $optional_usd = "\nقیمت فروش دلاری (اختیاری)";
                if ($data == 1) {
                    $t = "📦 اطلاعات محصول را هر کدام در یک خط بفرستید:

شناسهٔ سرویس
قیمت فروش (تومان)
نام محصول (اختیاری)
حداقل (اختیاری)
حداکثر (اختیاری){$optional_usd}

نام و محدودهٔ تعداد را می‌توان از وب‌سرویس گرفت.
برای ارسال قیمت فروش دلاریِ خط ششم، هر پنج خط قبلی را پر کنید.

نمونه:
325
{$sale_example}";
                } elseif ($data == 2) {
                    $t = "📦 اطلاعات محصول را هر کدام در یک خط بفرستید:

نام محصول
شناسهٔ سرویس (در صورت نبود، صفر)
قیمت فروش (تومان)
حداقل
حداکثر{$optional_usd}

نمونه:
ممبر
0
{$sale_example}
10
10000";
                } else {
                    $t = "📦 اطلاعات محصول را هر کدام در یک خط بفرستید:

نام محصول
قیمت فروش (تومان)
حداقل
حداکثر{$optional_usd}

نمونه:
ممبر
{$sale_example}
100
10000";
                }
                break;
            case 'product_manual_cost_unit':
                $t = 'واحد قیمت خرید محصول را انتخاب کنید.';
                break;
            case 'product_supplier_cost_unit':
                $t = 'قیمت خرید این سرویس در وب‌سرویس به دلار، تومان یا ریال است؟';
                break;
            case 'supplier_price_currency_prompt':
                $t = 'واحد قیمت‌هایی را که وب‌سرویس برمی‌گرداند انتخاب کنید. ربات در به‌روزرسانی محصولات از همین واحد استفاده می‌کند.';
                break;
            case 'product_supplier_select_currency':
                $t = 'ابتدا در «وب‌سرویس‌ها ← ویرایش وب‌سرویس»، واحد قیمت‌های این وب‌سرویس را ثبت کنید.';
                break;
            case 'update_api_cost_with_price':
                $t = 'با روشن بودن به‌روزرسانی قیمت فروش، قیمت خرید هم به‌روزرسانی می‌شود.';
                break;
            case 'product_cost_amount':
                $t = "مبلغ خرید را به {$data} بفرستید. مبنای قیمت خرید و فروش باید یکی باشد، مثلاً هر هزار واحد یا کل پکیج.";
                break;
            case 'product_cost_invalid':
                $t = 'مبلغ خرید را به‌صورت عدد معتبر و بدون واحد وارد کنید.';
                break;
            case 'product_cost_missing_usd':
                $t = 'برای تبدیل قیمت دلاری وب‌سرویس به تومان، ابتدا نرخ دلار را در تنظیمات پرداخت ثبت کنید.';
                break;
            case 'product_supplier_service_missing':
                $t = 'شناسهٔ سرویس در فهرست وب‌سرویس پیدا نشد.';
                break;
            case 'product_add_preview':
                $p = $data[0];
                $cat = $data[1];
                $name_show = json_decode($p['name']);
                $cat_name = getCategoryHierarchy($cat['id']);
                $t = "📋 پیش‌نمایش محصول — قبل از ثبت بررسی کنید:

نام: <code>{$name_show}</code>
دسته‌بندی:
{$cat_name}
قیمت: <code>" . nformat(product_base_price($p), 10) . "</code> تومان";
                if (!empty($p['is_usd'])) {
                    $t .= "
قیمت دلاری: <code>" . nformat($p['price_usd'], 10) . "</code> دلار (حالت دلاری روشن ✅)";
                }
                if (isset($p['cost_amount'])) {
                    $unit = product_cost_currency_label($p['cost_currency']);
                    $amount = nformat($p['cost_amount'], 10);
                    $cost = product_cost_base($p);
                    $t .= "\nقیمت خرید: <code>{$amount}</code> {$unit}";
                    if ($cost !== null && !in_array($p['cost_currency'], ['irt', 'raw'], true)) {
                        $t .= ' = <code>' . nformat($cost, 10) . "</code> تومان";
                    }
                    if ($cost === null || (!empty($p['is_usd']) && get_option('usd_rate', 0) <= 0)) {
                        $t .= "\nبرای محاسبهٔ سود، نرخ دلار را در تنظیمات پرداخت ثبت کنید.";
                    } else {
                        $sell = num_calc(product_base_price($p));
                        $profit = $sell - $cost;
                        $margin = $sell > 0 ? ' (' . nformat($profit / $sell * 100, 2) . '٪ از فروش)' : '';
                        $label = $profit < 0 ? 'زیان' : 'سود';
                        $t .= "\n{$label} در مبنای قیمت محصول: <code>" . nformat(abs($profit), 10) . "</code> تومان{$margin}";
                    }
                } else {
                    $t .= "\nقیمت خرید: ثبت نشده";
                }
                $t .= "
حداقل: <code>" . number_format((float) $p['min']) . "</code>
حداکثر: <code>" . number_format((float) $p['max']) . "</code>";
                if (($p['api'] ?? 'noapi') !== 'noapi') {
                    $t .= "
وب سرویس: " . json_decode($p['api']) . "
ایدی سرویس: <code>{$p['service']}</code>";
                }
                $t .= "

برای ثبت نهایی تایید کنید، یا اطلاعات را دوباره ارسال کنید:";
                break;
            case 'product_add_5':
                $category = getCategoryHierarchy($data[0]);
                $name_product = $data[1];
                $price = nformat($data[2], 10);
                $min = number_format((float) $data[3]);
                $max = number_format((float) $data[4]);
                $t = "✅ محصول با مشخصات زیر وارد شد:
دسته:
<code>{$category}</code>
نام محصول: <code>$name_product</code>
قیمت: <code>$price</code>

حداقل: <code>$min</code>
حداکثر: <code>$max</code>
🔹🔸🔹🔸🔹🔸🔹🔸🔹🔸🔹🔸

✏️ توضیحات محصول را وارد کنید:

{$GLOBALS['key_admin']['html_input_help']}";
                break;
            case 'product_add_error_1':
                $t = "❌ با عرض پوزش مشکلی پیش آمده است.";
                break;
            case 'product_add_error_2':
                $t = "❌ محصولی با این اسم از قبل وجود دارد.";
                break;
            case 'product_add_error_3':
                $t = "❌ مقادیر عددی اشتباه وارد شده‌اند. فقط عدد بفرستید.";
                break;
            case 'product_add_error_4':
                $t = "❌ حداکثر تعداد کاراکتر مجاز برای اسم 130 عدد است. لطفاً نام کمتری وارد کنید.";
                break;
            case 'product_add_error_5':
                $t = "❌ موارد خواسته شده را در 4 خط (یا 5 خط در صورت داشتن قیمت دلاری) ارسال کنید.";
                break;
            case 'product_add_error_6':
                $t = "❌ محصول در وب سرویس مورد نظر یافت نشد.";
                break;
            case 'product_add_error_7':
                $t = "❌ خطا در دریافت اطلاعات از وب سرویس.";
                break;
            case 'product_add_error_8':
                $t = "❌ موارد را در تعداد خط درست ارسال کنید (حداکثر 6 خط در صورت داشتن قیمت دلاری).";
                break;
            case 'product_add_confirmed_alert':
                $t = "✅ محصول ثبت شد.";
                break;
            case 'product_preview_expired':
                $t = "⌛️ این پیش‌نمایش دیگر معتبر نیست.";
                break;
            case 'product_add_retry_wait':
                $t = "🔄 در انتظار ارسال مجدد اطلاعات محصول...";
                break;
            case 'update_api_product_ok':
                $t = "✅ محصول با موفقیت اضافه شد.";
                break;
            case 'update_api_product_nok':
                $t = "❌ محصول اضافه نشد.";
                break;
            case 'update_api_product_error_1':
                $t = "❌ خطا در پردازش محصول.";
                break;
            case 'product_add_error_9':
                $t = "❌ وب سرویس انتخابی یافت نشد.";
                break;
            case 'product_add_error_10':
                $t = "❌ وب سرویس باید از نوع اسمارت پنل باشد.";
                break;
            case 'product_add_type':
                $t = "🎯 نوع سرویس محصول را انتخاب کنید:

🔵 معمولی: سفارش عادی
💬 کامنت دلخواه: ابتدا کامنت گرفته می‌شود
📦 پکیجی: قیمت دونه‌ای بدون تقسیم";
                break;
            case 'product_add_error_type':
                $t = "❌ لطفا از گزینه‌های موجود انتخاب کنید.";
                break;
            case 'product_add_repeat':
                $t = "🔄 در صورت نیاز به اضافه کردن محصول دیگری در این دسته، وب سرویس آن را مشخص کنید:";
                break;
            case 'product_add_repeat_2':
                # $data null = the description was just shown as a preview
                $t = $data === null ? "✅ توضیحات بالا ثبت شد." : "✅ توضیحات زیر ثبت شد:\n" . escapeHtml((string) $data);
                $t .= "

در صورت نیاز به اضافه کردن محصول دیگری در این دسته، وب سرویس آن را مشخص کنید:";
                break;
            case 'edit_shop_1':
                $t = "🛍 انتخاب کنید:";
                break;
            case 'edit_shop_error_0':
                $t = "❌ محصولی وجود ندارد.";
                break;
            case 'edit_shop_error_1':
                $t = "❌ دسته‌بندی وجود ندارد.";
                break;
            case 'edit_shop_error_2':
                $t = "❌ هیچ دسته‌بندی یافت نشد.";
                break;
            case 'edit_shop_error_3':
                $t = "❌ محصولی وجود ندارد.";
                break;
            case 'edit_category':
                $category = is_array($data) ? implode(' › ', $data) : $data;
                $t = "🔄 برای ویرایش این دسته، بر روی دکمه زیر کلیک کنید:
دسته‌بندی: $category";
                break;
            case 'edit_shop_2':
                $t = "🔄 انتخاب کنید:";
                break;
            case 'edit_shop_3':
                $t = "🔄 انتخاب کنید:";
                break;
            case 'edit_product':
                if (is_array($data)) {
                    $t = "🔄 برای ویرایش این محصول، بر روی دکمه زیر کلیک کنید:
محصول: {$data[0]}
دسته‌بندی: " . implode(' › ', $data[1]);
                } else {
                    $t = "🔄 برای ویرایش این محصول، بر روی دکمه زیر کلیک کنید:
دسته‌بندی: $data";
                }
                break;
            case 'edit_category_info':
                $category = $data['0'];
                $name = json_decode($category['name'], true);
                $ordering = $category['ordering'];
                $under = ($data['1']) ? 'دارد' : 'ندارد';
                $pattern = category_link_pattern($category['id']);
                $pattern_name = $pattern ? escapeHtml(link_pattern_label($pattern)) : 'تنظیم نشده';
                $date = ($data['2']) ? "\n" . jdate('Y/m/d H:i:s') : null;
                $t = "ℹ️ اطلاعات فعلی:
نام دسته: {$name}
زیر دسته: {$under}
پترن دسته‌بندی: {$pattern_name}
اولویت نمایش: {$ordering}{$date}";
                break;
            case 'edit_products_panel':
                $t = "🔄 انتخاب کنید:";
                break;
            case 'edit_under_info':
                $category = $data['0'];
                $category_by = getCategoryHierarchy($category['id']);
                $name = json_decode($category['name'], true);
                $ordering = $category['ordering'];
                $pattern = category_link_pattern($category['id']);
                $pattern_name = $pattern ? escapeHtml(link_pattern_label($pattern)) : 'تنظیم نشده';
                $date = ($data['1']) ? "\n" . jdate('Y/m/d H:i:s') : null;
                $t = "ℹ️ اطلاعات فعلی: {$name}
دسته بالایی:
{$category_by}
پترن دسته‌بندی: {$pattern_name}
اولویت نمایش: {$ordering}{$date}";
                break;
            case 'edit_product_info':
                $product = $data['0'];

                $service_details = '';
                if ($product['api'] !== 'noapi') {
                    $service = escapeHtml(api_display_name($product['api']));
                    $service_id = escapeHtml((string) $product['service']);
                    $confirm = ($product['confirm'] > 0) ? "سفارش‌های " . number_format((float) $product['confirm']) . " عدد و بیشتر نیاز به تایید دارند" : 'بدون نیاز به تایید';
                    $service_details = "\nشناسهٔ سرویس: {$service_id}\nتایید سفارش: {$confirm}";
                } else {
                    $service = 'دستی';
                }

                $product_type_display = '';
                switch ($product['type']) {
                    case 'default':
                        $product_type_display = 'معمولی 🔵';
                        break;
                    case 'custom_comments':
                        $product_type_display = 'کامنت دلخواه 💬';
                        break;
                    case 'package':
                        $product_type_display = 'پکیجی 📦';
                        break;
                    default:
                        $product_type_display = 'معمولی 🔵';
                        break;
                }

                $is_single = (int) $product['min'] === 1 && (int) $product['max'] === 1;
                $price_unit = $is_single ? 'برای یک عدد' : ($product['type'] == 'package' ? 'هر ۱ عدد' : 'هر ۱۰۰۰ عدد');
                $discount = (int) $product['discount'];
                $discount_text = $discount < 0 ? "{$discount}% (تخفیف)" : ($discount > 0 ? "+{$discount}% (افزایش قیمت)" : '0% (بدون تغییر)');
                $product['name'] = escapeHtml((string) json_decode($product['name']));
                $product['final_price'] = nformat(price_percent(product_base_price($product), $product['discount']), 10);
                $product['price'] = nformat(product_base_price($product), 10);
                $info = trim((string) $product['info']) !== '' ? '<code>' . escapeHtml($product['info']) . '</code>' : 'ندارد';
                $category_by = getCategoryHierarchy($product['category_id']);

                $usd_line = '';
                if (!empty($product['is_usd'])) {
                    $usd_line = "\n💵 قیمت فروش ثبت‌شده به دلار: " . nformat($product['price_usd'], 10);
                    if (get_option('usd_rate', 0) <= 0) {
                        $usd_line .= "\nبرای محاسبهٔ قیمت تومانی، نرخ دلار را ثبت کنید.";
                    }
                }

                $ordering = $product['ordering'];
                $pattern_name = escapeHtml(link_pattern_label(product_link_pattern($product)));
                $pin_text = !empty($product['is_pin']) ? '✅ روشن (اول لیست نمایش داده می‌شود)' : '❌ خاموش';
                $cost = product_cost_base($product);
                $cost_line = $cost === null ? 'ثبت نشده' : nformat($cost, 10) . " تومان";
                if (isset($product['cost_amount'], $product['cost_currency']) && $product['cost_currency'] !== 'irt') {
                    $original_cost = nformat($product['cost_amount'], 10) . ' ' . product_cost_currency_label($product['cost_currency']);
                    $cost_line = $cost === null ? $original_cost : "{$original_cost} ({$cost_line})";
                }

                $date = ($data['1']) ? "\n" . jdate('Y/m/d H:i:s') : null;
                $t = "ℹ️ اطلاعات فعلی محصول:
اسم: {$product['name']}
دسته‌بندی:
{$category_by}

اولویت : {$ordering}
📌 پین: {$pin_text}

قیمت: {$product['price']} تومان ({$price_unit})
قیمت خرید: {$cost_line}
تغییر قیمت: {$discount_text}
قیمت نهایی: {$product['final_price']} تومان{$usd_line}

حداقل: " . number_format((float) $product['min']) . "
حداکثر: " . number_format((float) $product['max']) . "
نوع سرویس: {$product_type_display}
وب سرویس: {$service}{$service_details}
الگو-پترن: {$pattern_name}
توضیحات:
{$info}{$date}";
                break;
            case 'edit_info':
                global $key_admin;
                # $data[1] = the product row for the product options (see edit_info in admin/step.php)
                $p = is_array($data[1] ?? null) ? $data[1] : [];
                $is_single = (int) ($p['min'] ?? 0) === 1 && (int) ($p['max'] ?? 0) === 1;
                $unit = $is_single ? 'قیمت همان یک عدد' : (($p['type'] ?? '') == 'package' ? 'قیمت هر ۱ عدد (هر پکیج)' : 'قیمت هر ۱۰۰۰ عدد');
                $is_manual = ($p['api'] ?? '') === 'noapi';
                $unit_help = "• واحد قیمت به نوع سرویس بستگی دارد:
   - معمولی و کامنت دلخواه: قیمت هر ۱۰۰۰ عدد
   - پکیجی: قیمت هر ۱ عدد (هر پکیج)
   - اگر حداقل و حداکثر هر دو 1 باشد: قیمت همان یک عدد";
                switch ($data['0']) {
                    case 'name':
                        $what = ($data[2] ?? '') == 'product' ? 'محصول' : 'دسته‌بندی';
                        $current = escapeHtml((string) ($data[1] ?? ''));
                        $t = "🔤 اسم جدید {$what} را ارسال کنید:

اسم فعلی: <code>{$current}</code>

• حداکثر ۱۳۰ کاراکتر (هر حرف فارسی دو کاراکتر حساب می‌شود؛ یعنی حدود ۶۵ حرف فارسی).
• اسم نباید با {$what} دیگری در همین دسته‌بندی یکی باشد.";
                        break;
                    case 'ordering':
                        $what = ($data[4] ?? '') == 'product' ? 'محصولات' : 'دسته‌ها';
                        $t = "🔢 اولویت نمایش را با یک عدد وارد کنید:

اولویت فعلی: {$data[3]}
اولویت {$what} همین دسته: از {$data['1']} تا {$data['2']}

• این عدد فقط وقتی اثر دارد که چینش روی «{$key_admin['sort_custom']}» باشد؛ چینش کلی از «{$key_admin['display_product']}» در بخش محصولات و چینش هر دسته از دکمه «{$key_admin['product_edit_option']['sort']}» همان دسته تنظیم می‌شود.
• در چینش صعودی عدد کوچک‌تر بالاتر نمایش داده می‌شود و در چینش نزولی برعکس.
• عدد تکراری هم مجاز است؛ موارد هم‌اولویت به ترتیب زمان ساخت نمایش داده می‌شوند.";
                        break;
                    case 'delete':
                        if (($data[1] ?? '') == 'product') {
                            $t = "❌ آیا از حذف این محصول مطمئن هستید؟

این کار برگشت‌پذیر نیست. سفارش‌های قبلی این محصول در ربات باقی می‌مانند.
اگر فقط نمی‌خواهید محصول نمایش داده شود، از «{$key_admin['status_product']}» آن را خاموش کنید.";
                        } else {
                            $t = "❌ آیا از حذف این دسته‌بندی مطمئن هستید؟

⚠️ همه‌ی زیردسته‌ها و محصولات داخل آن هم حذف می‌شوند و این کار برگشت‌پذیر نیست. سفارش‌های قبلی در ربات باقی می‌مانند.
اگر فقط نمی‌خواهید دسته نمایش داده شود، از «{$key_admin['status_product']}» آن را خاموش کنید.";
                        }
                        break;
                    case 'price':
                        $current = nformat($p['price'] ?? 0, 10);
                        $usd_warning = !empty($p['is_usd'])
                            ? "\n\n⚠️ حالت دلاری این محصول روشن است؛ تا وقتی روشن باشد این قیمت استفاده نمی‌شود و قیمت از «{$key_admin['product_edit_option']['price_usd']}» × نرخ دلار حساب می‌شود."
                            : '';
                        $t = "💰 قیمت جدید را به تومان ارسال کنید:

قیمت فعلی: {$current} تومان ({$unit})

{$unit_help}
• فقط عدد بزرگ‌تر از صفر، بدون «تومان» و جداکننده؛ اعشار مجاز است (مثلاً 12500 یا 0.5).
• «{$key_admin['product_edit_option']['discount']}» محصول و تخفیف شخصی کاربر روی همین قیمت حساب می‌شود.{$usd_warning}";
                        break;
                    case 'price_usd':
                        $cur_usd = nformat($p['price_usd'] ?? 0, 10);
                        $usd_status = !empty($p['is_usd']) ? '✅ روشن' : '❌ خاموش';
                        $t = "💵 قیمت دلاری محصول را ارسال کنید:

مقدار فعلی: {$cur_usd} دلار ({$unit})
وضعیت دلاری این محصول: {$usd_status}

• مبنای تعداد این قیمت هم مثل قیمت اصلی است ({$unit}).
• اعشار مجاز است (مثلاً 0.85). عدد 0 قیمت دلاری را پاک می‌کند.

⚠️ این عدد فقط زمانی برای کاربر محاسبه می‌شود که وضعیت «دلاری» محصول روشن باشد (از دکمه کنار بروزرسانی در صفحه اطلاعات محصول). در آن حالت، قیمت نهایی = این عدد × نرخ دلار فعلی ربات.";
                        break;
                    case 'cost_unit':
                        $current = 'ثبت نشده';
                        if (isset($p['cost_amount'], $p['cost_currency'])) {
                            $current = nformat($p['cost_amount'], 10) . ' ' . product_cost_currency_label($p['cost_currency']);
                        } elseif (($p['cost_price'] ?? 0) > 0) {
                            $current = nformat($p['cost_price'], 10) . ' تومان';
                        }
                        $t = "واحد قیمت خرید را انتخاب کنید.\n\nقیمت خرید فعلی: {$current}";
                        break;
                    case 'min':
                        $cur_min = number_format((float) ($p['min'] ?? 0));
                        $cur_max = number_format((float) ($p['max'] ?? 0));
                        $t = "🔢 حداقل و حداکثر تعداد سفارش را در دو خط ارسال کنید (خط اول حداقل، خط دوم حداکثر):

محدوده فعلی: {$cur_min} تا {$cur_max}

مثال:
<code>100
10000</code>

• هر دو عدد صحیح و بزرگ‌تر از صفر باشند و حداقل از حداکثر بیشتر نباشد.
• اگر هر دو را 1 بگذارید محصول تکی می‌شود: کاربر تعداد وارد نمی‌کند و قیمت محصول، قیمت همان یک عدد است.
• در نوع «{$key_admin['product_service_type']['custom_comments']}» این محدوده، تعداد کامنت‌هایی است که کاربر می‌فرستد.";
                        break;
                    case 'info':
                        $t = "✏️ توضیحات جدید محصول را ارسال کنید:

• این متن در صفحه‌ی خرید محصول به کاربر نشان داده می‌شود.
• تگ‌های HTML تلگرام مثل <code>&lt;b&gt;پررنگ&lt;/b&gt;</code>، <code>&lt;i&gt;کج&lt;/i&gt;</code>، <code>&lt;code&gt;کد&lt;/code&gt;</code> و <code>&lt;a href=\"https://...\"&gt;متن&lt;/a&gt;</code> حفظ می‌شوند و تگ‌های دیگر حذف می‌شوند.
• اگر متن قابل نمایش نباشد (مثلاً تگی بسته نشده باشد)، ذخیره نمی‌شود و دلیلش گفته می‌شود.

{$key_admin['html_input_help']}";
                        break;
                    case 'api':
                        $current = $is_manual ? $key_admin['no_api'] : escapeHtml(api_display_name($p['api'] ?? ''));
                        $t = "📡 وب سرویس این محصول را انتخاب کنید:

وب سرویس فعلی: {$current}

پس از انتخاب وب‌سرویس، شناسهٔ سرویس را در پیام بعدی وارد کنید.";
                        if (!$is_manual) {
                            $t .= "\nبا انتخاب «{$key_admin['no_api']}»، سفارش‌های جدید برای انجام دستی به کانال سفارش‌ها می‌روند.";
                        }
                        break;
                    case 'discount':
                        $current = (int) ($p['discount'] ?? 0);
                        $final = $p ? nformat(price_percent(product_base_price($p), $current), 10) : 0;
                        $t = "🈹 درصد تغییر قیمت این محصول را ارسال کنید (عدد صحیح از -100 تا 100):

مقدار فعلی: {$current}% (قیمت نهایی فعلی: {$final} تومان)

• عدد منفی یعنی تخفیف؛ مثلاً -10 یعنی قیمت ۱۰٪ کمتر.
• عدد مثبت یعنی افزایش قیمت؛ مثلاً 20 یعنی قیمت ۲۰٪ بیشتر.
• 0 یعنی بدون تغییر و -100 یعنی رایگان.
• اگر کاربر تخفیف شخصی داشته باشد، بعد از این درصد روی قیمت حساب می‌شود.";
                        break;
                    case 'confirm':
                        $current = (int) ($p['confirm'] ?? 0);
                        $current = $current > 0 ? "سفارش‌های " . number_format($current) . " عدد و بیشتر نیاز به تایید دارند" : 'خاموش (همه‌ی سفارش‌ها مستقیم به وب سرویس ارسال می‌شوند)';
                        $t = "✅ حداقل تعداد سفارشی که قبل از ارسال به وب سرویس باید توسط ادمین تایید شود را وارد کنید:

وضعیت فعلی: {$current}

• مثال: 5000 یعنی سفارش‌های 5000 عدد و بیشتر اول برای تایید ادمین می‌آیند و سفارش‌های کمتر مستقیم ارسال می‌شوند.
• 1 یعنی همه‌ی سفارش‌ها نیاز به تایید دارند.
• 0 یعنی بدون تایید؛ همه‌ی سفارش‌ها مستقیم به وب سرویس ارسال می‌شوند.";
                        break;
                    case 'service':
                        $current = escapeHtml((string) ($p['service'] ?? ''));
                        $t = "🔑 ایدی سرویس را ارسال کنید:

ایدی فعلی: <code>{$current}</code>

• شماره‌ی سرویس (Service ID) همین محصول در سایت وب سرویس است؛ از لیست سرویس‌های همان سایت بردارید.
• اگر اشتباه باشد سفارش در وب سرویس ثبت نمی‌شود یا سرویس دیگری سفارش داده می‌شود.";
                        break;
                    case 'type':
                        $types = $key_admin['product_service_type'];
                        $current = $types[$p['type'] ?? 'default'] ?? $types['default'];
                        $t = "🎯 نوع سرویس را انتخاب کنید:

نوع فعلی: {$current}

• {$types['default']}: کاربر تعداد را وارد می‌کند؛ قیمت محصول برای هر ۱۰۰۰ عدد است.
• {$types['custom_comments']}: کاربر کامنت‌ها را می‌فرستد (هر خط یک کامنت)؛ تعداد سفارش برابر تعداد خطوط است و قیمت برای هر ۱۰۰۰ عدد حساب می‌شود.
• {$types['package']}: کاربر تعداد پکیج را وارد می‌کند؛ قیمت محصول برای هر ۱ عدد (هر پکیج) است.

⚠️ با عوض کردن نوع، معنی قیمت هم عوض می‌شود؛ بعد از تغییر، «{$key_admin['product_edit_option']['price']}» را بررسی کنید.";
                        break;
                    default:
                        break;
                }
                break;
            case 'ok_delete_products':
                $t = "✅ انجام شد.";
                break;
            case 'edit_product_api_service':
                $supplier = escapeHtml(api_display_name($data));
                $t = "شناسهٔ سرویس این محصول در وب‌سرویس «{$supplier}» را ارسال کنید.";
                break;
            case 'edit_product_api_missing':
                $t = 'وب‌سرویس انتخاب‌شده حذف شده است. برگردید و وب‌سرویس دیگری انتخاب کنید.';
                break;
            case 'error_edit_product_1':
                $t = "❌ اسم وارد شده در همین دسته‌بندی تکراری است. اسم دیگری بفرستید.";
                break;
            case 'error_edit_product_2':
                $t = "❌ لطفاً فقط یک عدد ارسال کنید (مثلاً 5).";
                break;
            case 'error_edit_product_3':
                $t = "❌ عدد نامعتبر است. فقط عدد را بدون واحد، حرف و جداکننده بفرستید (مثلاً 12500 یا 0.5).";
                break;
            case 'error_edit_product_4':
                $t = "❌ حداقل و حداکثر را به صورت عدد صحیح در دو خط جدا ارسال کنید. مثال:
<code>100
10000</code>";
                break;
            case 'error_edit_product_5':
                $t = "❌ از دکمه‌های ربات استفاده کنید.";
                break;
            case 'error_edit_product_6':
                $t = "❌ یک عدد صحیح بین -100 تا 100 وارد کنید؛ مثلاً -10 برای ۱۰٪ تخفیف یا 20 برای ۲۰٪ افزایش قیمت.";
                break;
            case 'error_edit_product_7':
                $t = "❌ یک عدد صحیح 0 یا بیشتر ارسال کنید (0 یعنی بدون تایید).";
                break;
            case 'error_edit_product_8':
                $t = "❌ اسم بیش از حد طولانی است. حداکثر ۱۳۰ کاراکتر (هر حرف فارسی دو کاراکتر حساب می‌شود).";
                break;
            case 'error_edit_product_9':
                $t = "❌ حداقل و حداکثر باید بزرگ‌تر از صفر باشند و حداقل از حداکثر بیشتر نباشد.";
                break;
            case 'error_edit_product_10':
                $t = "❌ ایدی سرویس نامعتبر است. شماره‌ی سرویس را از سایت وب سرویس کپی کنید و بفرستید.";
                break;
            case 'error_edit_product_type':
                $t = "❌ لطفا از گزینه‌های موجود نوع سرویس انتخاب کنید.";
                break;
            case 'update_api_1':
                $t = "🔄 وب سرویس مورد نظر خود را انتخاب کنید:";
                break;
            case 'update_api_info_1':
                $t = "📂 افزودن تمامی دسته بندی ها به صورت خودکار\n\nربات تمام دسته‌بندی‌های موجود در وب‌سرویس را بررسی می‌کند و دسته‌هایی که در ربات وجود ندارند را اضافه می‌کند.\n\n⚠️ محصول اضافه نمی‌شود، فقط دسته‌بندی‌ها.";
                break;
            case 'update_api_info_2':
                $t = "🛍 افزودن تمامی محصولات به صورت خودکار\n\nربات محصولات وب‌سرویس را بررسی می‌کند و فقط محصولاتی که دسته‌بندی‌شان در ربات وجود دارد را اضافه می‌کند.\n\n⚠️ محصولات تکراری مجدداً اضافه نمی‌شوند.";
                break;
            case 'update_api_info_3':
                $t = "📂 انتخاب و افزودن دسته بندی ها به صورت انتخابی\n\nلیست دسته‌بندی‌های وب‌سرویس نشان داده می‌شود. می‌توانید دسته‌های مورد نظر را یکی یکی انتخاب و اضافه کنید.\n\n⚠️ محصول اضافه نمی‌شود، فقط دسته‌بندی‌ها.";
                break;
            case 'update_api_info_4':
                $t = "🛍 انتخاب و افزودن محصولات به صورت انتخابی\n\nلیست محصولات وب‌سرویس نشان داده می‌شود. می‌توانید محصولات مورد نظر را یکی یکی انتخاب کنید و به دسته‌بندی دلخواه اضافه کنید.\n\n⚠️ دسته‌بندی از قبل باید در ربات وجود داشته باشد.";
                break;
            case 'update_api_info_5':
                $t = "📦 افزودن تمامی محصولات و دسته بندی ها\n\nتمام دسته‌بندی‌ها و محصولات وب‌سرویس که در ربات وجود ندارند به صورت کامل و خودکار اضافه می‌شوند.\n\n⚠️ این گزینه ممکن است تعداد زیادی محصول اضافه کند.";
                break;
            case 'update_api_info_6':
                $t = "🔄 بروزرسانی محصولات فعلی\n\nمحصولات موجود در ربات با اطلاعات جدید وب‌سرویس بروز می‌شوند (قیمت، اسم، توضیحات و محدوده سفارش بر اساس تنظیمات انتخاب‌شده).\n\n💡 اگر گزینه «محدوده سفارش» روشن باشد، محصولاتی که در وب‌سرویس حذف شده‌اند خاموش می‌شوند و آن‌هایی که هنوز هستند روشن می‌مانند.";
                break;
            case 'update_api_info_7':
                $t = "📦 افزودن یک دسته انتخابی و محصولاتش بصورت خودکار\n\nدستهٔ وب‌سرویس را انتخاب کنید و مشخص کنید که به عنوان دستهٔ اصلی یا زیردستهٔ یکی از دسته‌های اصلی ثبت شود. اگر دسته در مقصد وجود داشته باشد، محصولات جدید به همان دسته اضافه می‌شوند.";
                break;
            case 'update_api_import_category':
                $t = "📦 دستهٔ مورد نظر را از فهرست وب‌سرویس انتخاب کنید.";
                break;
            case 'update_api_import_destination':
                $category = escapeHtml($data[0]);
                $t = "📦 دستهٔ وب‌سرویس: {$category}\n\nبرای ثبت به عنوان زیردسته، یکی از دسته‌های اصلی زیر را انتخاب کنید. دسته‌های دارای محصول مستقیم در این فهرست نمایش داده نمی‌شوند.";
                if (!$data[1]) {
                    $t = "📦 دستهٔ وب‌سرویس: {$category}\n\nدستهٔ اصلیِ بدون محصول مستقیم برای انتخاب به عنوان والد وجود ندارد. می‌توانید این دسته را به عنوان دستهٔ اصلی ثبت کنید.";
                }
                break;
            case 'update_api_import_parent_unavailable':
                $t = "❌ این دسته دیگر برای انتخاب به عنوان والد در دسترس نیست. دستهٔ دیگری را انتخاب کنید.";
                break;
            case 'update_api_import_services_failed':
                $t = "❌ دریافت محصولات این دسته از وب‌سرویس ناموفق بود. دوباره تلاش کنید.";
                break;
            case 'update_api_import_no_categories':
                $t = "❌ دسته‌ای برای واردکردن از این وب‌سرویس یافت نشد.";
                break;
            case 'update_api_import_busy':
                $t = "⏳ عملیات دیگری در حال انجام است. دوباره تلاش کنید.";
                break;
            case 'update_api_2':
                $t = "🔄 تنظیمات عملیات را انتخاب کنید، سپس تایید کنید:";
                break;
            case 'update_api_2_type6':
                $t = "🔄 تنظیمات بروزرسانی محصولات فعلی را انتخاب کنید، سپس تایید کنید:

💡 روش قیمت:
📈 فقط افزایش — اگر قیمت جدید وب‌سرویس از قیمت فعلی محصول کمتر بود، قیمت تغییر نمی‌کند (قیمت هرگز کاهش پیدا نمی‌کند).
🔄 همیشه بروز — قیمت همیشه با نرخ جدید وب‌سرویس جایگزین می‌شود، چه بیشتر چه کمتر.

💡 واحد خرید از تنظیمات وب‌سرویس خوانده می‌شود. اگر «تبدیل دلار به تومان» خاموش باشد، عدد دریافتی مبنای قیمت‌گذاری است و نرخ دلار در آن ضرب نمی‌شود.";
                break;
            case 'update_api_wait':
                $t = "⏳ در حال انجام عملیات، لطفاً صبر کنید...";
                break;
            case 'update_api_ok':
                switch ($data['0']) {
                    case '1':
                        $t = "✅ تعداد {$data['1']} دسته‌بندی به ربات اضافه شد.";
                        break;
                    case '2':
                        $t = "✅ تعداد {$data['1']} محصول به ربات اضافه شد.";
                        break;
                    case '6':
                        $t = "✅ تعداد {$data['1']} محصول به‌روز شد و تعداد {$data['2']} محصول به دلیل غیرفعال شدن در وب سرویس خاموش شد.";
                        break;
                    case '7':
                        if (isset($data['2']) && $data['2'] == 1) {
                            if ($data['1'] > 0) {
                                $t = "⚠️ این دسته‌بندی قبلاً وجود داشت و {$data['1']} محصول جدید به آن اضافه شد.";
                            } else {
                                $t = "⚠️ این دسته‌بندی قبلاً وجود داشت و محصول جدیدی اضافه نشد.";
                            }
                        } else {
                            if ($data['1'] > 0) {
                                $t = "✅ تعداد {$data['1']} محصول برای دسته‌بندی انتخاب‌شده اضافه شد.";
                            } else {
                                $t = "✅ دسته‌بندی اضافه شد، اما محصول جدیدی برای افزودن یافت نشد.";
                            }
                        }
                        break;
                    default:
                        break;
                }
                break;
            case 'update_api_add_category_1':
                $t = "🔄 نوع این دسته‌بندی را مشخص کنید:";
                break;
            case 'auto_update_panel':
                $rule = $data['rule'];
                $api_name = escapeHtml($data['api_name']);
                if (!$rule) {
                    $t = "⏱ بروزرسانی خودکار محصولات
وب‌سرویس: {$api_name}

برای این وب‌سرویس بروزرسانی خودکار تعریف نشده است.

با ایجاد آن، ربات خودش در بازه‌ای که تعیین می‌کنید (حداقل ۱ ساعت) محصولات فعلی همین وب‌سرویس را با تنظیماتی که انتخاب می‌کنید بروز می‌کند و گزارش را برای مدیران می‌فرستد.";
                    break;
                }
                $s = $rule['settings'];
                $mark = function ($v) {
                    return $v ? '✅' : '❌';
                };
                $price_line = $mark($s['price']);
                if ($s['price']) {
                    $price_line .= ($s['price_type'] == 1) ? ' (📈 فقط افزایش)' : ' (🔄 همیشه بروز)';
                }
                $next = '—';
                if ($rule['status']) {
                    $next = ((int) $rule['last_run'] > 0) ? jdate('Y/m/d H:i', (int) $rule['last_run'] + max(60, (int) $rule['interval_min']) * 60) : 'به‌زودی';
                }
                $r = $rule['last_result'];
                if (!$r) {
                    $last = 'هنوز اجرا نشده';
                } elseif (!empty($r['ok'])) {
                    $last = jdate('Y/m/d H:i', $r['time']) . "\n✅ {$r['checked']} محصول بررسی شد | {$r['changed']} تغییر | {$r['off']} خاموش | {$r['re_enabled']} روشن";
                    if (!empty($r['suspicious'])) {
                        $last .= "\n⚠️ لیست وب‌سرویس مشکوک بود (بیش از نیمی از محصولات در آن نبودند)، بنابراین محصولی خاموش نشد.";
                    }
                } else {
                    $error = $this->atext('auto_update_error_reason', $r['error'] ?? '');
                    $last = jdate('Y/m/d H:i', $r['time'] ?? time()) . "\n❌ خطا: {$error}";
                    if ((int) $rule['fails'] > 1) {
                        $last .= " ({$rule['fails']} بار پشت‌سرهم)";
                    }
                }
                $t = "⏱ بروزرسانی خودکار محصولات
وب‌سرویس: {$api_name}

وضعیت: " . ($rule['status'] ? '✅ روشن' : '❌ خاموش') . "
بازه: " . auto_update_interval_label($rule['interval_min']) . "
اجرای بعدی: {$next}

⚙️ تنظیمات:
نام: " . $mark($s['name']) . "
قیمت: {$price_line}
محدوده + وضعیت: " . $mark($s['min']) . "
توضیحات: " . $mark($s['info']) . "
افزایش قیمت: {$s['up']}%
قیمت خرید: " . $mark($s['price'] || $s['cost']) . "
واحد قیمت‌های وب‌سرویس: " . (product_cost_currencies()[$data['currency']] ?? $key_admin['supplier_currency_unset']) . "
رند کردن: " . nformat(supplier_rounding_step($s, $data['currency']), 10) . ' ' . (supplier_keeps_price_number($s, $data['currency']) ? 'دلار' : 'تومان') . "
تبدیل دلار به تومان: " . ($data['currency'] === 'usd' ? $mark($s['convert_usd'] ?? 1) : '—') . "

📋 آخرین اجرا:
{$last}";
                break;
            case 'auto_update_settings':
                $t = "⚙️ تنظیمات بروزرسانی خودکار را انتخاب کنید، سپس ادامه را بزنید:

💡 همان تنظیمات «بروزرسانی محصولات فعلی» است و در هر بار اجرا اعمال می‌شود.

📈 فقط افزایش — اگر قیمت جدید از قیمت فعلی کمتر بود، قیمت تغییر نمی‌کند.
🔄 همیشه بروز — قیمت همیشه با نرخ جدید وب‌سرویس جایگزین می‌شود.

💡 محصولی که در وب‌سرویس نباشد خاموش می‌شود (اگر «محدوده + وضعیت» روشن باشد) و فقط همان محصول خودکار دوباره روشن می‌شود؛ محصولی که خودتان خاموش کرده‌اید روشن نمی‌شود.

💡 اگر «تبدیل دلار به تومان» روشن باشد، قیمت دلاری هنگام به‌روزرسانی با نرخ دلار تبدیل می‌شود. اگر خاموش باشد، عدد وب‌سرویس مستقیم در قیمت‌گذاری استفاده می‌شود.";
                break;
            case 'auto_update_interval':
                $t = "⏱ بازه بروزرسانی خودکار را انتخاب کنید:
(کمترین بازه ۱ ساعت است)";
                break;
            case 'auto_update_custom_iv':
                $t = "✏️ بازه را به دقیقه بفرستید:
(بین ۶۰ تا ۴۳۲۰۰ دقیقه)";
                break;
            case 'auto_update_iv_error':
                $t = "❌ مقدار نامعتبر است. عددی بین ۶۰ تا ۴۳۲۰۰ دقیقه بفرستید.";
                break;
            case 'auto_update_delete_confirm':
                $t = "🗑 بروزرسانی خودکار این وب‌سرویس حذف شود؟
محصولات دست نمی‌خورند و بعداً می‌توانید دوباره آن را بسازید.";
                break;
            case 'auto_update_deleted':
                $t = "✅ حذف شد.";
                break;
            case 'auto_update_nothing':
                $t = "❌ حداقل یکی از «نام»، «قیمت»، «محدوده + وضعیت» یا «توضیحات» باید روشن باشد.";
                break;
            case 'auto_update_report':
                [$api_name, $checked, $changed, $off, $re_enabled, $suspicious, $url, $recovered] = $data;
                $api_name = escapeHtml($api_name);
                $t = "⏱ بروزرسانی خودکار — {$api_name}\n\n✅ {$changed} محصول تغییر کرد (از {$checked} محصول)";
                if ($off) {
                    $t .= "\n🔴 {$off} محصول خاموش شد";
                }
                if ($re_enabled) {
                    $t .= "\n🟢 {$re_enabled} محصول دوباره روشن شد";
                }
                if ($suspicious) {
                    $t .= "\n⚠️ لیست وب‌سرویس مشکوک بود (بیش از نیمی از محصولات در آن نبودند)، بنابراین محصولی خاموش نشد.";
                }
                if ($recovered) {
                    $t .= "\n✅ ارتباط با وب‌سرویس دوباره برقرار شد.";
                }
                $t .= "\n\n📊 گزارش:\n{$url}";
                break;
            case 'auto_update_error_reason':
                $t = match ($data) {
                    'usd_rate' => 'نرخ دلار ربات ثبت نشده است',
                    'supplier_currency' => $this->atext('product_supplier_select_currency'),
                    default => escapeHtml((string) $data),
                };
                break;
            case 'auto_update_failed':
                [$api_name, $error] = $data;
                $api_name = escapeHtml($api_name);
                $error = $this->atext('auto_update_error_reason', $error);
                $t = "❌ بروزرسانی خودکار «{$api_name}» انجام نشد.\nدلیل: {$error}\n\nمحصولی تغییر نکرد و در بازه بعدی دوباره تلاش می‌شود.";
                break;
            case 'update_report_link':
                $report_url = $data[0];
                $variant = $data[1] ?? 'update';
                if ($variant === 'category') {
                    $category = escapeHtml($data[2]);
                    $title = "📊 گزارش دسته «{$category}»:";
                } elseif ($variant === 'final') {
                    $title = "📊 گزارش نهایی:";
                } else {
                    $title = "📊 گزارش بروزرسانی:";
                }
                $t = "{$title}\n{$report_url}";
                break;
            case 'delete_all_1':
                $t = "❌ عملیات فوق را تایید می‌کنید؟

$data";
                break;
            case 'delete_all_2':
                $t = "❌ عملیات فوق را تایید می‌کنید؟

$data";
                break;
            case 'delete_all_3':
                $t = "✅ انجام شد.";
                break;
            case 'display_product':
                $s = date('s');
                $t = "🔍 انتخاب کنید $s";
                break;
            case 'DIFF_TIME_1':
                $t = "⏰ اختلاف فعلی: {$data} ساعت
ربات تاریخ و ساعت شمسی را بر پایهٔ ساعت تهران نمایش می‌دهد. این تنظیم زمان نمایش را جلو یا عقب می‌برد. مقدار <code>0.5</code> زمان را ۳۰ دقیقه جلو و <code>-0.5</code> آن را ۳۰ دقیقه عقب می‌برد. برای نمایش ساعت تهران، ۰ وارد کنید.";
                break;
            case 'usd_rate_interval_error':
                $t = "❌ مقدار نامعتبر است. عدد بین {$data[0]} تا {$data[1]} وارد کنید.";
                break;
            case 'usd_rate_updated':
                $t = "✅ نرخ دلار با موفقیت بروزرسانی شد: " . nformat($data, 4, '.', ',') . " تومان";
                break;
            case 'usd_rate_auto_notify':
                $new_rate = $data[0];
                $old_rate = $data[1];
                $auto_starz = $data[2];
                $starz_rate = $data[3];
                $starz_line = $auto_starz ? "\n⭐️ قیمت استارز: " . nformat($starz_rate, 4) . " تومان" : '';
                $t = "💵 نرخ دلار بروزرسانی شد\n\n"
                    . "نرخ جدید: " . nformat($new_rate, 4, '.', ',') . " تومان\n"
                    . "نرخ قبلی: " . nformat($old_rate, 4, '.', ',') . " تومان"
                    . $starz_line
                    . "\n\n🕐 " . jdate('Y/m/d H:i');
                break;
            case 'usd_rate_update_failed':
                $t = "❌ خطا در دریافت نرخ دلار از منبع خارجی. لطفاً دوباره تلاش کنید.";
                break;
            case 'send_int_min_one':
                $t = "❌ لطفاً عدد صحیح بیشتر از ۱ وارد کنید.";
                break;
            case 'min_more_than_max':
                $t = "❌ حداقل نمی‌تواند بیشتر از حداکثر ({$data}) باشد!";
                break;
            case 'max_less_than_min':
                $t = "❌ حداکثر نمی‌تواند کمتر از حداقل ({$data}) باشد!";
                break;
            case 'last_cron':
                $cron = $data['0'];
                $cron_done = $data['1'];
                $cron_auto = $data['2'];
                $t = "⏰ آخرین کرون همگانی: $cron
⏰ آخرین کرون سفارشات: $cron_done
⏰ آخرین کرون خودکار: $cron_auto
برای دریافت لینک کرون‌ها: /cron_link";
                break;
            case 'cron_link_busy':
                $t = '⏳ دریافت توکن کرون در حال انجام است. چند ثانیه دیگر /cron_link را بفرستید.';
                break;
            case 'cron_link':
                $se  = type_text($data['0'], 'c');
                $se2 = type_text($data['1'], 'c');
                $se3 = type_text($data['2'], 'c');
                $t = "📤 کرون همگانی:\n$se\n================\n📦 کرون سفارشات:\n$se2\n================\n⚙️ کرون خودکار (نرخ دلار و...):\n$se3";
                break;
            case 'access_tx':
                $t = "🔐 دسترسی‌های شما از پنل مدیریت:";
                break;
            case 'status_order':
                $order = $data;
                if ($order['api'] != 'noapi') {
                    $api = '🔗 وب سرویس: ' . json_decode($order['api']);
                    if ($order['code_api'] != 0) {
                        $code = "کد: {$order['code_api']}\n";
                    } else {
                        $code = 0;
                    }
                    $result = $api . "\n" . $code;
                } else {
                    $result = "🛒 سفارش دستی می‌باشد.";
                }
                $t = "📋 وضعیت سفارش: " . order_status_label($order['status']) . "\n$result\n";
                break;
            case 'cancel_order':
                $t = "❌ سفارش لغو شد.";
                break;
            case 'order_completed':
                $t = '✅ سفارش تکمیل شد.';
                break;
            case 'order_cancel_confirm':
                $t = '⚠️ برای لغو سفارش و برگشت وجه، تا ۶۰ ثانیه دوباره همین دکمه را بزنید.';
                break;
            case 'cant_cancel_order':
                $t = '❌ این سفارش در وضعیت فعلی قابل لغو نیست.';
                break;
            case 'confirm_order':
                $t = "✅ سفارش تایید شد.";
                break;
            case 'send_answer':
                if ($data) {
                    $pm = type_text('لینک پیام', 'a', $data);
                } else {
                    $pm = null;
                }
                $t = "✉️ لطفاً پاسخ خود را ارسال کنید:
$pm";
                break;
            case 'send_answer_ok':
                $t = "✅ پیام با موفقیت ارسال شد.";
                break;
            case 'set_user_card':
                if ($data) {
                    $pm = type_text('لینک پیام', 'a', $data);
                } else {
                    $pm = null;
                }
                $t = "💳 شماره کارت کاربر را ارسال کنید. توجه کنید از این پس تمامی تراکنشات کاربر می‌بایست با این کارت پرداخت شود:
$pm";
                break;
            case 'card_already_reviewed':
                $t = 'این درخواست احراز کارت قبلاً بررسی شده است.';
                break;
            case 'set_user_card_ok':
                $t = "✅ شماره کارت ثبت شد.";
                break;
            case 'set_user_card_int':
                $t = '❌ شمارهٔ کارت باید ۱۶ تا ۱۹ رقم باشد.';
                break;
            case 'sended':
                $t = "✅ ارسال شد.";
                break;
            case 'error_add_products_auto_1':
                $t = "❌ هیچ دسته‌بندی یافت نشد. لطفاً ابتدا حداقل یک دسته‌بندی به ربات اضافه کنید.";
                break;
            case 'error_add_products_auto_2':
                $t = "🔢 درصد افزایش قیمت‌ها را وارد کنید:
در صورت وارد کردن 0، هیچ درصدی افزایش و یا کاهش اعمال نمی‌شود.";
                break;
            case 'error_add_products_auto_3':
                $t = "🔢 عدد مورد نظر برای رند شدن را وارد کنید:
برای مثال در صورت وارد کردن عدد 100، قیمت به نزدیک‌ترین صدگان رو به بالا رند می‌شود و در صورت وارد کردن -100 به نزدیک‌ترین صدگان رو به پایین رند می‌شود.
برای دست نخوردن و رند نشدن عدد 0 را ارسال کنید.";
                break;
            case 'send_pm_result':
                $t = "✅ ارسال شد:
$data";
                break;
            case 'update_api_error_1':
                $t = "❌ هیچ وب سرویسی یافت نشد.";
                break;
            case 'status_off':
                $t = "❌ خاموش شد.";
                break;
            case 'status_on':
                $t = "✅ روشن شد.";
                break;
            case 'sort_by':
                $t = "🔄 انتخاب کنید:";
                break;
            case 'order_by':
                $t = "🔄 انتخاب کنید:";
                break;
            case 'custom_sort_show':
                $name = escapeHtml($data[0]);
                $content = $data[1];
                $sort_by = $data[2];
                $sort = $data[3];
                $rows = $data[4];
                $t = "📂 دسته‌بندی: $name
📦 محتوای دسته: $content

📊 براساس: $sort_by
🔄 صعودی/نزولی: $sort
📋 چینش ردیف‌ها: $rows

گزینه‌ای که تنظیم نشود از تنظیم کلی پیروی می‌کند.";
                break;
            case 'custom_sort_row':
                $t = "🔢 چینش ردیف‌های این دسته را به صورت زیر ارسال کنید:

1-2-2-3

در مثال بالا، ردیف اول تکی، ردیف دوم و سوم دوتایی و ردیف چهارم سه‌تایی نمایش داده می‌شود و از ردیف پنجم دوباره از اول تکرار می‌شود.
هر عدد بین 1 تا 8 باشد.

برای برگشت به تنظیم کلی عدد 0 را ارسال کنید.
برای انصراف «{$data}» را بزنید.";
                break;
            case 'custom_sort_row_error':
                $t = "❌ فرمت نامعتبر است. مثل 1-2-2 ارسال کنید (هر عدد بین 1 تا 8) یا 0 برای تنظیم کلی.";
                break;
            case 'row_settings':
                $t = "🔢 نوع چینش خود را به صورت زیر ارسال کنید:

1-2-2-3

در مثال بالا، اولین ردیف تکی و ردیف دوم و سوم به صورت دوتایی و ردیف چهارم به صورت سه‌تایی نمایش داده می‌شود و از ردیف پنجم مجدد از تکی شروع می‌شود.
هر عدد بین 1 تا 8 است (حداکثر 8 دکمه در یک ردیف) و حداکثر 20 عدد می‌توانید بنویسید.
بهترین تنظیم تا 5 ردیف می‌باشد.";
                break;
            case 'page_settings':
                $max = $data ?: STATUS_PAGE_MAX;
                $t = "🔢 تعداد در هر صفحه را وارد کنید (عدد بین 1 تا {$max}).";
                if ($max === PRODUCT_PAGE_MAX) {
                    $t .= "\nمقدار پیشنهادی برای نمایش عادی ۲۰ است. پنل روشن/خاموش به‌طور خودکار حداکثر ۴۵ محصول را در هر صفحه می‌آورد.";
                }
                break;
            case 'error_display_format':
                $t = "❌ لطفا عدد ارسال کنید.";
                break;
            case 'error_display_page':
                $t = "❌ یک عدد صحیح بین 1 تا {$data} بفرستید.";
                break;
            case 'error_display_rows':
                $t = "❌ فرمت نامعتبر است. مثل 1-2-2 ارسال کنید: هر عدد بین 1 تا 8 و حداکثر 20 عدد.";
                break;
            case 'patterns_1':
                $t = "🔤 انتخاب کنید:";
                break;
            case 'add_pattern_1':
                $t = '🔤 نام پترن را به فارسی یا انگلیسی بفرستید. نمونه‌: لینک اینستاگرام یا Instagram Link.';
                break;
            case 'add_pattern_2':
                $t = "📝 متن دریافت لینک را وارد کنید:\nاین متن برای راهنمایی کاربر موقع ارسال لینک نمایش داده میشود\n\n" . $GLOBALS['key_admin']['html_input_help'];
                break;
            case 'add_pattern_3':
                $t = "🔤 Regex دریافت لینک را وارد کنید:";
                break;
            case 'add_pattern_ok':
                $t = "✅ پترن با موفقیت اضافه شد.";
                break;
            case 'add_pattern_error_1':
                $t = '❌ یک نام فارسی یا انگلیسی با حداکثر ۶۰ نویسه وارد کنید. نام پیش فرض رزرو شده است.';
                break;
            case 'add_pattern_error_2':
                $t = '❌ پترن «' . escapeHtml((string) $data) . '» از قبل وجود دارد.';
                break;
            case 'add_pattern_error_4':
            case 'edit_pattern_error_4':
                $t = "❌ Regex معتبر نیست.";
                break;
            case 'edit_pattern_1':
                $t = "🔤 پترن مورد نظر خود را برای ویرایش انتخاب کنید:";
                break;
            case 'edit_pattern_info':
            case 'edit_pattern_updated':
                $pattern = $data;
                $regex = escapeHtml((string) $pattern['pattern']);
                $name = escapeHtml(link_pattern_label($pattern));
                $headline = $tx === 'edit_pattern_updated' ? '✅ پترن به‌روزرسانی شد.' : 'ℹ️ اطلاعات پترن';
                $t = "{$headline}\nنام: {$name}\n\nمتن دریافت لینک: {$pattern['text']}\n\nRegex دریافت لینک\n<pre>{$regex}</pre>";
                break;
            case 'edit_pattern_3':
                $t = "✏️ متن جدید دریافت لینک را وارد کنید:\n\n" . $GLOBALS['key_admin']['html_input_help'];
                break;
            case 'edit_pattern_4':
                $t = "🔤 Regex جدید دریافت لینک را وارد کنید:";
                break;
            case 'pattern_select_product':
                $t = 'پترن فعلی محصول «' . escapeHtml((string) $data) . '» است. پترن دریافت لینک را انتخاب کنید.';
                break;
            case 'pattern_select_category':
                $current = $data ? escapeHtml((string) $data) : 'تنظیم نشده';
                $t = "پترن فعلی دسته‌بندی: {$current}\nپترنی را انتخاب کنید تا برای همهٔ محصولات این دسته و زیردسته‌های آن استفاده شود.";
                break;
            case 'pattern_inherited':
                $t = $data ? 'این مورد از پترن «' . escapeHtml((string) $data) . '» در دستهٔ بالادستی استفاده می‌کند.'
                    : 'پترن این مورد در دستهٔ بالادستی تعیین شده است.';
                break;
            case 'pattern_missing':
                $t = '❌ پترن یا مورد انتخاب‌شده پیدا نشد.';
                break;
            case 'pattern_busy':
                $t = 'تغییر دیگری در پترن‌ها در حال ثبت است. چند ثانیه بعد دوباره تلاش کنید.';
                break;
            case 'delete_pattern_choose':
                $t = 'این پترن به محصول یا دسته‌بندی متصل است. پترن مقصد را برای انتقال اتصال‌ها انتخاب کنید.';
                break;
            case 'delete_pattern_confirm':
                $t = 'حذف پترن «' . escapeHtml((string) $data) . '» را تأیید می‌کنید؟';
                break;
            case 'delete_pattern_confirm_move':
                $t = 'اتصال محصولات و دسته‌بندی‌ها از «' . escapeHtml($data[0]) . '» به «'
                    . escapeHtml($data[1]) . '» منتقل می‌شود. انتقال و حذف پترن قبلی را تأیید می‌کنید؟';
                break;
            case 'delete_pattern_ok':
                $t = "✅ پترن با موفقیت حذف شد.";
                break;
            case 'delete_pattern_error_2':
                $t = 'در پترن پیش فرض فقط می‌توانید متن دریافت لینک را ویرایش کنید.';
                break;
            case 'send_reason_receipt':
                $t = "دلیل رد کردن پرداخت رو ارسال کن:";
                break;

            case 'send_up_receipt':
                $t = "مقدار موجودی مورد نظر رو وارد کن (به تومان):";
                break;

            case 'send_up_receipt_ok':
                $t = "✅ انجام شد.";
                break;
            case 'send_up_receipt_check':
                $usd = nformat($data);
                $t = "مبلغ وارد شده : $usd تومان\nایا این مبلغ را تایید میکنید؟";
                break;
            case 'receipt_ok':
                $t = "👆🏻 پرداخت با کد پیگیری {$data} با موفقیت تأیید شد.";
                break;

            case 'receipt_nok':
                $t = "👆🏻 پرداخت با کد پیگیری {$data} رد شد.";
                break;
            case 'checked_transaction':
                $t = "❌ تراکنش قبلا بررسی شده است.";
                break;
            case 'dot_text':
                $t = ".";
                break;
        }
        return $t;
    }
}
