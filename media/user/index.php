<?php
trait user_text
{
    public function text($tx, $data = null)
    {
        global $idbot;
        $t = '👈 لطفا انتخاب کنید :';
        switch ($tx) {
            case 'start':
                $start_text = $data;
                $t = $start_text;
                break;
            case 'back':
                $start_text = $data;
                $t = $start_text;
                break;
            case 'text_order':
                $text_order = $data;
                $t = $text_order;
                break;
            case 'error_text_key':
                $t = "❌ دستور شما ناشناخته است، لطفا از منوی ربات استفاده کنید.";
                break;
            case 'spam':
                $time_block_spam = $data;
                $t = "🚫 به دلیل اسپم به مدت $time_block_spam ثانیه از ربات مسدود شدید.
📛 لطفاً از تکرار این رفتار خودداری کنید.";
                break;
            case 'wallet_top_up':
                $t = 'برای ثبت سفارش، از بخش «شارژ حساب» در منوی اصلی کیف پولت را شارژ کن.';
                break;
            case 'faq':
                $t = $data;
                break;
            case 'faq_empty':
                $t = "سوالات متداولی ثبت نشده است.";
                break;
            case 'rules':
                $t = $data;
                break;
            case 'rules_gate':
                $t = "📜 قوانین\n\n{$data}\n\n⚠️ برای ثبت سفارش، قوانین را بخوانید و با دکمه‌ی زیر تایید کنید.";
                break;
            case 'rules_accepted':
                $t = "✅ قوانین پذیرفته شد.";
                break;
            case 'rules_accepted_msg':
                $t = "✅ قوانین را پذیرفتید. حالا می‌توانید سفارش خود را ثبت کنید.";
                break;
            case 'rules_empty':
                $t = "قوانینی ثبت نشده است.";
                break;
            case 'off_all':
                $t = "❌ این بخش تا اطلاع ثانوی غیرفعال میباشد.";
                break;
            case 'lock_channel':
                $channels = $data;
                if (is_array($channels)) {
                    $list = '';
                    $lock_info = lock_info();
                    $kinds = ['channel' => 0, 'group' => 0];
                    foreach ($channels as $ch) {
                        if ($ch) {
                            $title = (string) ($lock_info[$ch]['title'] ?? '');
                            $kind = lock_kind((string) $ch, $lock_info);
                            $kinds[$kind]++;
                            $icon = $kind === 'group' ? '👥 گروه' : '📢 کانال';
                            if (str_starts_with((string) $ch, '-')) {
                                $list .= "\n{$icon}: " . ($title !== '' ? $title : $ch);
                            } else {
                                $list .= "\n{$icon}: @{$ch}" . ($title !== '' ? " ({$title})" : '');
                            }
                        }
                    }
                    if ($kinds['channel'] && $kinds['group']) {
                        $what = 'کانال‌ها و گروه‌های';
                    } elseif ($kinds['group']) {
                        $what = $kinds['group'] > 1 ? 'گروه‌های' : 'گروه';
                    } else {
                        $what = $kinds['channel'] > 1 ? 'کانال‌های' : 'کانال';
                    }
                    $t = "👈 برای استفاده از ربات ابتدا باید عضو {$what} اطلاع رسانی ما شوید:" . $list . "\nپس از عضویت روی « ✅ عضو شدم » کلیک کنید.";
                } else {
                    $t = "👈 برای استفاده از ربات ابتدا باید عضو کانال اطلاع رسانی ما شوید، \n@{$channels}\n پس از عضویت در کانال روی دکمه « ✅ عضو شدم » کلیک کنید.";
                }
                break;
            case 'ok_support':
                $t = '✅ پیام شما با موفقیت برای پشتیبانی ارسال شد، لطفا تا پاسخ پیام خود از ارسال پیام مجدد خودداری کنید.

• پیام شما در اسرع وقت پاسخ داده میشود.';
                break;
            case 'send_msg':
                $t = '📌 درخواست خود را با رعایت قوانین و با احترام در قالب یک پیام ارسال کنید.';
                break;
            case 'reason_support':
                $t = "👇 لطفا موضوع تیکت خود را انتخاب کنید :";
                break;
            case 'pending_support':
                $t = "❌ خطا

👈 به سقف تعداد تیکت‌های بدون پاسخ رسیده‌اید. برای ارسال تیکت جدید، منتظر پاسخ پشتیبانی بمانید.

🌹 با سپاس از صبر و شکیبایی شما" . ($data ? "\n\n❓ تا آن زمان می‌توانید پاسخ سوال خود را در «سوالات متداول» ببینید." : '');
                break;
            case 'comment_request':
                $t = "💬 لطفا کامنت‌های دلخواه خود را وارد کنید:

📝 هر خط یک کامنت جداگانه محسوب می‌شود
🔢 تعداد کامنت‌ها = تعداد سفارش شما
🔸 مثال:
کامنت اول
کامنت دوم
کامنت سوم

✅ این کامنت‌ها همراه با سفارش شما ثبت خواهند شد.";
                break;
            case 'comment_min_error':
                $t = "❌ خطا: تعداد کامنت‌ها کمتر از حداقل مجاز است!

🔢 حداقل تعداد کامنت مورد نیاز: " . $data['1'] . "
💡 لطفاً حداقل " . $data['1'] . " کامنت وارد کنید.";
                break;
            case 'comment_max_error':
                $t = "❌ خطا: تعداد کامنت‌ها بیشتر از حداکثر مجاز است!

🔢 حداکثر تعداد کامنت مجاز: " . $data['1'] . "
💡 لطفاً حداکثر " . $data['1'] . " کامنت وارد کنید.";
                break;
            case 'use_bot_keyboards':
                $t = '❌ لطفا از دکمه های ربات استفاده کنید.';
                break;
            case 'support':
                $t = "📌 درخواست خود را با رعایت قوانین و با احترام در قالب یک پیام ارسال کنید.
• در صورتی که در سفارش خود مشکلی دارید حتما کد پیگیری سفارش را ارسال کنید.";
                break;
            case 'off_support':
                $t = "❌ پشتیبانی غیرفعال میباشد.";
                break;
            case 'info':
                $first_name = $data[1];
                $last_name = $data[2];
                $user = $data[4];
                $fid = $user['user_id'];
                $balance = nformat($user['balance']);
                $number_order = $user['number_order'];
                $amount_paid = nformat($user['amount_paid']);
                $amount_spent = nformat($user['amount_spent']);
                $discount = nformat($user['discount']);
                $discount_tx = null;
                if ($discount != 0) {
                    $discount_tx = "\n🎁 میزان تخفیف برای شما : $discount %\n";
                }
                $join_date = jdate('Y/m/d', $user['join_date']);

                if ($data[0] == 1) {

                    $t = "📝 نام اکانت شما : <a href ='tg://user?id={$fid}'>$first_name $last_name</a>
🔢 آیدی عددی شما : <code>{$fid}</code>

🛒 تعداد سفارشات : <code>{$number_order}</code>
💸 مجموع پرداخت شما : <code>{$amount_paid}</code>
🛍 مجموع خرید شما : <code>{$amount_spent}</code>
$discount_tx
💰 موجودی شما : <code>{$balance}</code> تومان

⏰ تاریخ عضویت : <code>{$join_date}</code>

🤖 | @{$idbot}";
                } elseif ($data[0] == 2) {
                    $referral_id = $user['referral_id'];
                    $referral = $user['referral'];
                    $gift = nformat($user['gift']);
                    $gift_referral = nformat($user['gift_referral']);
                    $gift_payment = nformat($user['gift_payment']);
                    $t = "📝 نام اکانت شما : <a href ='tg://user?id={$fid}'>$first_name $last_name</a>
🔢 آیدی عددی شما : <code>$fid</code>

🛒 تعداد سفارشات : <code>{$number_order}</code>
💸 مجموع پرداخت شما : <code>{$amount_paid}</code>
🛍 مجموع خرید شما : <code>{$amount_spent}</code>

💰 درآمد شما : <code>{$gift}</code>
🫂 تعداد زیر مجموعه ها :  <code>{$referral}</code>
🎊 هدیه زیر مجموعه گیری : <code>{$gift_referral}</code>
🤑 پورسانت زیرمجموعه‌ها : <code>{$gift_payment}</code>
$discount_tx
💰 موجودی شما : <code>{$balance}</code> تومان

⏰ تاریخ عضویت : <code>{$join_date}</code>

🤖 | @{$idbot}";
                } elseif ($data[0] == 3) {
                    $referral_id = $user['referral_id'];
                    $referral = $user['referral'];
                    $gift = nformat($user['gift']);
                    $gift_payment = nformat($user['gift_payment']);
                    $t = "📝 نام اکانت شما : <a href ='tg://user?id={$fid}'>$first_name $last_name</a>
🔢 آیدی عددی شما : <code>$fid</code>

🛒 تعداد سفارشات : <code>{$number_order}</code>
💸 مجموع پرداخت شما : <code>{$amount_paid}</code>
🛍 مجموع خرید شما : <code>{$amount_spent}</code>

💰 درآمد شما : <code>{$gift}</code>
🫂 تعداد زیر مجموعه ها :  <code>{$referral}</code>
🤑 پورسانت زیرمجموعه‌ها : <code>{$gift_payment}</code>
$discount_tx

💰 موجودی شما : <code>{$balance}</code> تومان

⏰ تاریخ عضویت : <code>{$join_date}</code>

🤖 | @{$idbot}";
                } elseif ($data[0] == 4) {
                    $referral_id = $user['referral_id'];
                    $referral = $user['referral'];
                    $gift = nformat($user['gift']);
                    $gift_referral = nformat($user['gift_referral']);
                    $t = "📝 نام اکانت شما : <a href ='tg://user?id={$fid}'>$first_name $last_name</a>
🔢 آیدی عددی شما : <code>$fid</code>

🛒 تعداد سفارشات : <code>{$number_order}</code>
💸 مجموع پرداخت شما : <code>{$amount_paid}</code>
🛍 مجموع خرید شما : <code>{$amount_spent}</code>

💰 درآمد شما : <code>{$gift}</code>
🫂 تعداد زیر مجموعه ها :  <code>{$referral}</code>
🎊 هدیه زیر مجموعه گیری : <code>{$gift_referral}</code>
$discount_tx

💰 موجودی شما : <code>{$balance}</code> تومان

⏰ تاریخ عضویت : <code>{$join_date}</code>

🤖 | @{$idbot}";
                }
                break;
            case 'status':
                $t = "✅ لطفا انتخاب کنید :";
                break;
            case 'last_order':
                # rich message (sm_rich_user / edt_rich_user); $data is the <tr> rows of last_order_row
                $t = "<h3>🔰 سفارشات شما</h3>
<table bordered striped compact>
<tr><td align=\"right\"><b>سفارش</b></td><td align=\"right\"><b>وضعیت</b></td><td align=\"right\"><b>تعداد · مبلغ (تومان)</b></td><td align=\"right\"><b>لینک</b></td></tr>
{$data}</table>";
                break;
            case 'last_order_row':
                $order = $data;
                $status_fa = user_order_status_label($order['status']);
                $code = $order['id'];
                $link = escapeHtml((string) $order['link']);
                $count = $order['count'];
                $price = nformat((float) $order['price']);
                $date = jdate('Y/m/d - H:i', $order['date']);
                $order_decode = json_decode($order['product'], true);
                $category = escapeHtml(implode(' › ', (array) ($order_decode['category'] ?? [])));
                $product = escapeHtml((string) ($order_decode['product'] ?? ''));
                $discount = order_discount_details($order);
                $discount_label = $discount ? '<br/>🎟 ' . nformat($discount['discount']) . ' تومان تخفیف' : '';

                $t = "<tr><td align=\"right\"><b>{$product}</b><br/>{$category}<br/>🔍 #{$code} · {$date}</td><td align=\"right\">{$status_fa}</td><td align=\"right\">{$count} · {$price}{$discount_label}</td><td align=\"right\"><code>{$link}</code></td></tr>\n";

                break;
            case 'not_order':
                $t = "❌ شما هیچ سفارشی ثبت نکرده اید.";
                break;
            case 'last_payment':
                # rich message (sm_rich_user / edt_rich_user); $data is the <tr> rows of last_payment_row
                $t = "<h3>💸 پرداخت‌های شما</h3>
<table bordered striped compact>
<tr><td align=\"right\"><b>پیگیری</b></td><td align=\"right\"><b>مبلغ (تومان)</b></td><td align=\"right\"><b>وضعیت</b></td><td align=\"right\"><b>تاریخ</b></td></tr>
{$data}</table>";
                break;
            case 'last_payment_row':
                $payment = $data;
                $amount = nformat((float) $payment['amount']);
                $date = jdate('Y/m/d - H:i', $payment['date']);
                $code = $payment['id'];
                $track = "🔍 ربات: #{$code}";
                switch ($payment['status']) {
                    case '1':
                        $stp = '✅ موفق';
                        $track .= '<br/>💎 درگاه: <code>' . escapeHtml((string) $payment['tracking_code']) . '</code>';
                        break;
                    case '2':
                    case '3':
                        $stp = '⭕️ فاکتور پرداخت نشده';
                        break;
                    case '0':
                        $stp = '❌ ناموفق';
                        break;
                    case '4':
                        $stp = '⌛ منقضی شده';
                        break;
                    default:
                        $t = '';
                        break 2;
                }
                $t = "<tr><td align=\"right\">{$track}</td><td align=\"right\">{$amount}</td><td align=\"right\">{$stp}</td><td align=\"right\">{$date}</td></tr>\n";
                break;
            case 'not_payment':
                $t = "❌ شما پرداختی انجام نداده اید.";
                break;
            case 'order_code':
                $t = "⁉️🔍 کد پیگیری را ارسال کنید :";
                break;
            case 'info_order_status':
                $order = $data;
                $status_fa = user_order_status_label($order['status']);
                $code = $order['id'];
                $link = escapeHtml((string) $order['link']);
                $count = $order['count'];
                $price = nformat((float) $order['price']);
                $date = jdate('Y/m/d - H:i', $order['date']);
                $order_decode = json_decode($order['product'], true);
                $sefaresh = escapeHtml(implode("\n", (array) ($order_decode['category'] ?? [])) . "\n" . ($order_decode['product'] ?? ''));
                $discount_text = order_discount_receipt_text(order_discount_details($order), show_paid: false);
                $discount_text = $discount_text !== '' ? "\n{$discount_text}" : '';

                $t = "❔ نوع سفارش : \n{$sefaresh}\n🔰 وضعیت سفارش : {$status_fa} | 🔍 کد پیگیری : {$code}\n📍 اطلاعات سفارش : {$link} | 💠 تعداد : {$count} |💰 هزینه سفارش : $price تومان{$discount_text}\n{$date}\n-------\n";

                break;
            case 'wrong_code':
                $t = "❌ کد پیگیری اشتباه میباشد !";
                break;
            case 'ban':
                $t = "❌ اکانت شما مسدود میباشد.";
                break;
            case 'fyk':
                $t = "❗️ این دکمه نمایشی است ❗️";
                break;
            case 'close':
                $t = "❌ پنل مورد نظر بسته شد.";
                break;
            case 'not_join':
                $t = "❌ شما هنوز عضو کانال نشدید.";
                break;
            case 'joined':
                $t = "✅ عضویت شما با موفقیت تایید شد.";
                break;
            case 'payment_authentication':
                $t = "🔒 در راستای افزایش امنیت در پرداخت ، شماره  خود را با استفاده از دکمه زیر برای ما ارسال نمایید.

❗️ ☎️ شماره شما نزد ما محفوظ است و امکان دسترسی به آن برای کسی مقدور نیست.";
                break;
            case 'wait_verify_card':
                $t = "❌ شما یک درخواست برای تایید کارت ارسال کرده اید، لطفا تا تعیین وضعیت آن صبر کنید.";
                break;
            case 'payment_selection':
                $t = "⁉️ لطفا روش پرداخت خود را انتخاب کنید :";
                break;
            case 'off_payment':
                $t = "❌ بخش پرداخت موقتا غیرفعال میباشد.";
                break;
            case 'payment_amount':
                $min_deposit = nformat((float) $data[0]);
                $max_deposit = nformat((float) $data[1]);
                $t = "💸 مبلغ مورد نظر خود را بین $min_deposit تومان تا $max_deposit تومان وارد کنید.";
                break;
            case 'link_payment':
                $t = "✅ لینک های پرداخت";
                break;
            case 'payment_key':
                $amount = $data[0];
                $payment = $data[1];
                $t = "$amount تومان | $payment";
                break;
            case 'payment_text':
                $user = $data[0];
                $fid = $user['user_id'];
                $balance = nformat($user['balance']);
                $code = $data[1];
                $amount = nformat($data[2]);
                if (isset($data[3])) {
                    $gift_code = $data[3];
                    $gift_code_amount = nformat($data[4]);
                    $gift_code_max = nformat($data[5]);
                    $t = "🔗 لینک پرداخت شما با موفقیت ایجاد شد !

♻️ پس از پرداخت وجه، حساب شما خودکار شارژ خواهد شد.

💾 شناسه : {$fid}
💰 موجودی : {$balance} تومان
🔎 شماره پیگیری : {$code}
🎁 کد تخفیف ثبت شده : $gift_code
🎁 درصد کد : $gift_code_amount %
🎁 حداکثر هدیه قابل دریافت : $gift_code_max

👇لطفا بر روی دکمه زیر کلیک کنید👇";
                } else {
                    $t = "🔗 لینک پرداخت شما با موفقیت ایجاد شد !

♻️ پس از پرداخت وجه، حساب شما خودکار شارژ خواهد شد.

💾 شناسه : {$fid}
💰 موجودی : {$balance} تومان
🔎 شماره پیگیری : {$code}

👇لطفا بر روی دکمه زیر کلیک کنید👇";
                }
                break;
            case 'payment_int':
                $t = "❌ مبلغ وارد شده صحیح نمیباشد، لطفا مبلغ درخواستی خود را با اعداد انگلیسی و بر حسب تومان ارسال کنید.";
                break;
            case 'gift_code':
                $t = "کد تخفیف خود را ارسال کنید";
                break;
            case 'wrong_gift_code':
                $t = "❌ کد تخفیف ارسالی نامعتبر میباشد.";
                break;
            case 'off_allpayment':
                $t =  "❌ پرداخت آنلاین غیرفعال میباشد.";
                break;
            case 'payment_mistake':
                $t = "❌ مشکلی پیش آمد، لطفا 5 دقیقه دیگر مجددا تلاش فرمایید.";
                break;
            case 'daily_limit_exceeded':
                $limit = $data['0'];
                $daily_total = $data['1'];
                $remaining = $data['2'];
                $verifyShow = $data['3'];
                if($verifyShow){
                    $verifyShow = "👇 دکمه احراز هویت را فشار دهید تا مراحل احراز هویت را آغاز کنید.";
                }else{
                    $verifyShow = "";
                }
                $t = "🚫 محدودیت تراکنش روزانه
                
❌ شما به حد مجاز تراکنش روزانه رسیده‌اید!

📊 اطلاعات تراکنش:
💰 حد مجاز روزانه: {$limit} تومان
💳 مجموع تراکنش‌های امروز: {$daily_total} تومان
🔢 باقی‌مانده: {$remaining} تومان

💡 برای افزایش محدودیت، حساب خود را احراز هویت کنید.
🔐 کاربران احراز هویت شده محدودیت ندارند.

{$verifyShow}

⏰ محدودیت فردا بازنشانی می‌شود.";
                break;
            case 'verify_disabled':
                $t = "❌ احراز هویت در حال حاضر غیرفعال است.
                
لطفاً با پشتیبانی تماس بگیرید.";
                break;
            case 'daily_limit_exceeded_help':
                $t = "❗️ لطفاً از دکمه‌های موجود استفاده کنید:";
                break;
            case 'payment_authentication_wrong_code':
                $t = "❌ کد ارسالی شما صحیح نمیباشد.";
                break;
            case 'payment_authentication_int':
                $t = "❌ لطفاً فقط عدد وارد کنید.";
                break;
            case 'payment_authentication_send_sms':
                $t = "📲 یک پیامک حاوی کد فعالسازی به شماره شما فرستاده شد، جهت فعالسازی لطفا کد را وارد کنید :";
                break;
            case 'payment_authentication_send_sms_again':
                $t = "❌ لطفا شماره خود را دوباره وارد کنید.";
                break;
            case 'payment_authentication_just_key':
                $t = "👇 لطفاً فقط با استفاده از دکمه زیر شماره خود را تایید کنید.";
                break;
            case 'payment_authentication_wrong_number':
                $t = "❌ شماره ارسالی با اکانت شما تطابق ندارد.";
                break;
            case 'payment_authentication_not_iran':
                $t = "👈🏻🇮🇷 این ربات تنها برای شماره های ایران فعال میباشد!

🔴 شماره شما مورد قبول نیست، لطفا فقط با شماره ایرانی(+98) وارد شوید.";
                break;
            case 'is_number_db':
                $t = "✔️ با شماره ارسالی شما کاربری از قبل ثبت نام کرده است.";
                break;
            case 'error':
                $t = "🚫 لینک پرداخت شما ساخته نشد !";
                break;
            case 'error_req':
                $t = "❌ درخواست شما نامعتبر است !";
                break;
            case 'iran_ip':
                $t =  "‼️ لطفا ابتدا فیلترشکن خود را خاموش و سپس اقدام به پرداخت کنید.";
                break;
            case 'time_payment_end':
                $t = "❌ زمان مجاز برای پرداخت به اتمام رسیده است.";
                break;
            case 'off_dargah':
                $t = "🛑 این درگاه غیرفعال میباشد.";
                break;
            case 'link_out':
                $t = "❌ لینک تراکنش فاقد اعتبار است، لطفاً مجدداً تلاش فرمایید.";
                break;
            case 'desc_payment':
                $fid = $data[0];
                $name = $data[1];
                $payment_file = $data[2];
                if ($payment_file == 'nowpayments') {
                    $t = "Charge Balance : $name | $fid";
                } else {
                    $t = "افزاش موجودی کاربر : $name | $fid";
                }
                break;
            case 'desc_starz':
                $amount = nformat($data);
                $t = "💠 مقدار شارژ حساب : $amount";
                break;

            case 'ok_payment':
                $pay = $data[0];
                $Amount = nformat($data[1]);
                $balanceold = nformat($data[2]);
                $balancenew = nformat(num_calc($data[2]) + num_calc($data[1]));
                $payment = $data[3];
                $channel = channel_tag($data[4]);
                $t = "✅ پرداخت شما موفقیت آمیز بود !

🔍 شماره پیگیری درگاه : <code>$pay</code>
💸 مبلغ پرداختی : $Amount
💰 موجودی قبلی : $balanceold تومان
💰 موجودی جدید : $balancenew تومان

با تشکر از اعتماد شما 🌹" . ($channel !== '' ? "\n📣 | $channel" : '');
                break;
            case 'cancel_payment':
                $t = "❌ تراکنش شما لغو شد !

👈 دلایل احتمالی :

1⃣. شما از پرداخت منصرف شده اید.
2⃣.  تراکنش شما با کارت ثبت نشده انجام شده است.";
                break;
            case 'payment_pending':
                $t = "⏳ تراکنش شما در دست بررسی است.

پرداخت شما هنوز توسط درگاه تایید نهایی نشده، لطفاً چند دقیقه دیگر دوباره تلاش کنید. در صورت تایید، موجودی شما به‌صورت خودکار افزایش می‌یابد.";
                break;
            case 'not_pay_payment':
                $t = "❌ تراکنش انجام نشد !";
                break;
            case 'not_pay_payment_card':
                $t = "📛 تراکنش شما با کارت احراز شده انجام نشده است، جهت اطلاعات بیشتر به پشتیبانی پیام دهید.";
                break;
            case 'error_payment':
                $t = "❌ خطایی رخ داده است.";
                break;
            case 'verify_msg':
                $t = $data;
                break;
            case 'just_card':
                $t = "💳 با یکی از کارت‌های تأییدشده پرداخت کنید.\n<code>" . implode("</code>\n<code>", $data) . '</code>';
                break;
            case 'card_already_verified':
                $t = 'حساب شما کارت تأییدشده دارد. برای تغییر یا افزودن کارت با پشتیبانی ربات هماهنگ کنید.';
                break;
            case 'send_verify_ok':
                $t = '✅ درخواست شما ارسال شد.

👈 نتیجه درخواست شما به زودی اعلام میشود.';
                break;
            case 'verify_send_failed':
                $t = 'ارسال درخواست احراز کارت انجام نشد. مدرک را دوباره بفرستید.';
                break;
            case 'vetify_just_photo':
                $t = "❌ لطفاً فقط عکس ارسال کنید.";
                break;
            case 'verify_just_video':
                $t = "❌ لطفاً فقط ویدیو ارسال کنید.";
                break;
            case 'no_verify':
                $t = '❌ اطلاعات ارسال شده توسط شما مورد پذیرش نیست.';
                break;
            case 'ok_verify':
                $card = $data;
                $t = "✅ کارت <code>{$card}</code> تأیید شد. برای پرداخت از کارت‌های تأییدشده استفاده کنید. برای تغییر یا افزودن کارت با پشتیبانی هماهنگ کنید.";
                break;
            case 'baner_tx':
                $baner_tx = $data[0];
                $fid = $data[1];
                $t = $baner_tx . "\nhttps://t.me/$idbot?start=$fid";
                break;
            case 'referral_text':
                if ($data[0] == 1) {
                    $gift_refrral = nformat($data[1]);
                    $commission = referral_commission_description();
                    $t = "👆🏻 بنر بالا حاوی لینک دعوت شما به ربات است !

🎁 با دعوت دوستان خود می‌توانید به ازای هر نفر {$gift_refrral} تومان هدیه بگیرید. پورسانت شما {$commission} است.

☑️ پس با زیرمجموعه گیری به راحتی میتوانید موجودی حساب خود را « کامــلا رایگان » افزایش دهید";
                } elseif ($data[0] == 2) {

                    $gift_refrral = nformat($data[1]);
                    $t = "🔺 بنر بالا حاوی لینک دعوت اختصاصی شما برای وروده به ربات است با اشتراک بنر برای گروه ها و دوستانتان موجودی جمع کنید.

◾️ با زیرمجموعه گیری به ازای هر دوست خود که دعوت میکنید {$gift_refrral} تومان هدیه میگیرد.";
                } else {

                    $commission = referral_commission_description();
                    $t = "🔺 بنر بالا حاوی لینک دعوت اختصاصی شما برای وروده به ربات است با اشتراک بنر برای گروه ها و دوستانتان موجودی جمع کنید.

◾️ پورسانت شما {$commission} است.";
                }
                break;

            case 'gift_start':
                $gift = nformat($data);
                $t = "😍 کاربر عزیز، به عنوان هدیه اولین ورود شما به ربات مبلغ $gift تومان به عنوان هدیه دریافت کردید !";
                break;
            case 'gift':
                if ($data[0] == 1) {
                    $commission = referral_commission_description();
                    $freebalance = nformat($data[1]);
                    $t = "🥳 تبریک !

👈 یک کاربر با استفاده از لینک دعوت شما وارد ربات شد و $freebalance تومان به موجودی شما افزوده شد.\n◾️🤑 پورسانت شما {$commission} است.";
                } elseif ($data[0] == 2) {
                    $commission = referral_commission_description();
                    $t = "🌟 یک کاربر با لینک دعوت شما وارد ربات شد.\nپورسانت شما {$commission} است.";
                } else {
                    $freebalance = nformat($data[1]);
                    $t = "🌟 تبریک ! یک کاربر با استفاده از لینک دعوت شما وارد ربات شده و $freebalance تومان به موجودی شما افزوده شد.";
                }
                break;
            case 'ok_commission':
                $commission = referral_commission_description();
                $t = "🤩 یک کاربر با کد دعوت شما وارد ربات شد. پس از تأیید شماره، {$commission} به شما تعلق می‌گیرد.";
                break;
            case 'referral_authentication':
                $t = "🔐 برای افزایش امنیت ربات و جلوگیری از زیرمجموعه گیری فیک فقط شماره های ایرانی قادر به ثبت نام در ربات میباشند.";
                break;
            case 'is_member':
                $t = "📌 شما از قبل عضو ربات بودید و نمیتوانید با لینک دعوت کسی وارد ربات شوید.";
                break;
            case 'not_new_id':
                $referral_id = $data;
                $t = "❌ کاربری با ایدی $referral_id یافت نشد.";
                break;
            case 'self_referral':
                $t = "😐 شما نمیتوانید زیرمجموعه خودتان شوید:/";
                break;
            case 'wrong_new_id':
                $t = "❌ آیدی معرف اشتباه است !";
                break;
            case 'referral_authentication_sms':
                $t = "📲 یک پیامک حاوی کد فعالسازی به شماره شما فرستاده شد، جهت فعالسازی لطفا کد را وارد کنید :";
                break;
            case 'again_referral_authentication':
                $t = "❌ لطفا شماره خود را دوباره وارد کنید.";
                break;
            case 'delay_time_sms':
                $time = $data - time();
                $t = "✅ یک پیام حاوی کد فعالسازی برای شما پیامک شده است.
👈 لطفا کد را وارد کنید.

❌ درصورتی که پیام برای شما ارسال نشده است لطفا $time ثانیه بعد تلاش کنید.";
                break;
            case 'not_iran_contact':
                $t = "👈🏻🇮🇷 این ربات تنها برای شماره های ایران فعال میباشد!

🔴 شماره شما مورد قبول نیست، لطفا فقط با شماره ایرانی(+98) وارد شوید.";
                break;
            case 'number_is_db':
                $t = "✔️ با شماره ارسالی شما کاربری از قبل ثبت نام کرده است.";
                break;
            case 'only_key_use_contact':
                $t = "👇 لطفاً فقط با استفاده از دکمه زیر شماره خود را تایید کنید.";
                break;
            case 'ok_number':
                $contactuser = $data[0];
                $fid = $data[1];
                $first_name = $data[2];
                $last_name = $data[3];
                $user = $data[4];
                $referral_id = $data[5];
                $time = jdate('Y/m/d - H:i');
                $t = "شماره : <code>$contactuser</code>
ایدی : <code>$fid</code>
اسم : <a href ='tg://user?id=$fid'>$first_name</a>
معرف : <a href ='tg://user?id=$referral_id'>$referral_id</a>
تاریخ ثبت نام : $time";
                break;
            case 'wrong_code_referral_authentication':
                $t = "❌ کد وارد شده صحیح نیست !";
                break;
            case 'int_code_referral_authentication':
                $t = "❌ لطفا فقط اعداد انگلیسی ارسال کنید.";
                break;
            case 'off_referral':
                $t = "❌ این بخش غیرفعال میباشد.";
                break;
            case 'info_referral':
                if ($data[0] == 1) {
                    $first_name = $data[1];
                    $last_name = $data[2];
                    $user = $data[4];
                    $fid = $user['user_id'];
                    $gift_spent = nformat(num_calc($user['gift_payment']) + num_calc($user['gift_referral']) - num_calc($user['gift']));
                    $gift = nformat($user['gift']);
                    $referral = $user['referral'];
                    $gift_referral = nformat($user['gift_referral']);
                    $gift_payment = nformat($user['gift_payment']);
                    $t = "👤 نام : <a href ='tg://user?id={$fid}'>$first_name $last_name</a>
👤 شناسه : <code>{$fid}</code>

💰 درآمد شما : <code>{$gift}</code>
🫂 تعداد زیر مجموعه ها :  <code>{$referral}</code>
🎊 هدیه زیر مجموعه گیری : <code>{$gift_referral}</code>
💢 هدیه مصرف شده : <code>$gift_spent</code>
🤑 پورسانت زیرمجموعه‌ها : <code>{$gift_payment}</code>

🤖 | @{$idbot}";
                } elseif ($data[0] == 2) {
                    $first_name = $data[1];
                    $last_name = $data[2];
                    $user = $data[4];
                    $fid = $user['user_id'];
                    $gift_spent = nformat(num_calc($user['gift_payment']) + num_calc($user['gift_referral']) - num_calc($user['gift']));
                    $gift = nformat($user['gift']);
                    $referral = $user['referral'];
                    $gift_referral = nformat($user['gift_referral']);
                    $t = "👤 نام : <a href ='tg://user?id={$fid}'>$first_name $last_name</a>
👤 شناسه : <code>{$fid}</code>

💰 درآمد شما : <code>{$gift}</code>
💰 هدیه مصرف شده : <code>$gift_spent</code>
💎 تعداد زیر مجموعه :  <code>{$referral}</code>
🛍 هدیه زیر مجموعه گیری : <code>{$gift_referral}</code>

@$idbot";
                } else {
                    $first_name = $data[1];
                    $last_name = $data[2];
                    $user = $data[4];
                    $fid = $user['user_id'];
                    $gift_spent = nformat(num_calc($user['gift_payment']) + num_calc($user['gift_referral']) - num_calc($user['gift']));
                    $gift = nformat($user['gift']);
                    $referral = $user['referral'];
                    $gift_referral = nformat($user['gift_referral']);
                    $gift_payment = nformat($user['gift_payment']);
                    $t = "👤 نام : <a href ='tg://user?id={$fid}'>$first_name $last_name</a>
👤 شناسه : <code>{$fid}</code>

💰 درآمد شما : <code>{$gift}</code>
💰 هدیه مصرف شده : <code>$gift_spent</code>
💎 تعداد زیر مجموعه :  <code>{$referral}</code>
🛍 پورسانت زیرمجموعه‌ها : <code>{$gift_payment}</code>

@$idbot";
                }
                break;
            case 'amount_gift_balance':
                $min = nformat($data[0]);
                $gift_balance = nformat($data[1]);
                $t = "✅ مبلغ مورد نظر خود را از $min تومان الی {$gift_balance} تومان وارد کنید.";
                break;
            case 'min_gift_balance':
                $min = nformat($data);
                $t = "❌ کمترین حد تبدیل $min تومان است.";
                break;
            case 'ok_gift_balance':
                $amount = nformat($data);
                $t = "✅ مبلغ {$amount} تومان به کیف پول شما انتقال داده شد.";
                break;
            case 'amount_gift_balance_wrong':
                $min = nformat((float) $data[0]);
                $gift_balance = nformat((float) $data[1]);
                $t = "❌ لطفا عددی از بازه $min تومان الی {$gift_balance} تومان وارد کنید.";
                break;
            case 'gift_balance_int':
                $t = "❌ لطفا مقدار مورد نظر خود را فقط به عدد وارد کنید.";
                break;
            case 'amount_withdraw_balance':
                $min = nformat((float) $data[0]);
                $gift_balance = nformat((float) $data[1]);
                $t = "❌ لطفا عددی از بازه $min تومان الی {$gift_balance} تومان وارد کنید.";
                break;
            case 'min_withdraw_balance':
                $min = nformat((float) $data);
                $t = "❌ کمترین حد برداشت $min تومان است !";
                break;
            case 'amount_withdraw_balance_wrong':
                $min = nformat((float) $data[0]);
                $gift_balance = nformat((float) $data[1]);
                $t = "❌ لطفا عددی از بازه $min تومان الی {$gift_balance} تومان وارد کنید.";
                break;
            case 'info_withdraw_balance':
                $t = "✅ لطفا اطلاعات کارت بانکی خود را با فرمت زیر بفرستید :
• شماره کارت - نام صاحب کارت - نام بانک";
                break;
            case 'ok_withdraw_balance':
                $code = $data;
                $t = "✅ درخواست شما ثبت شد !\n\n• کد پیگیری : $code";
                break;
            case 'error_withdraw_balance':
                $t = "با عرض پوزش مشکلی پیش آمده است مجددا تلاش کنید";
                break;
            case 'refral_gift_payment':
                $fid = $data[0];
                $name = $data[1];
                $Amount = nformat($data[2]);
                $gifi = nformat($data[3]);
                $t = "🥳 تبریک !
👥 زیر مجموعه شما <a href = 'tg://user?id=$fid'>$name</a> مقدار $Amount تومان حساب خود را شارژ کرد و مقدار $gifi پورسانت برای شما واریز شد";
                break;
            case 'refral_gift_order':
                $fid = $data[0];
                $name = $data[1];
                $Amount = nformat($data[2]);
                $gifi = nformat($data[3]);
                $t = "🥳 تبریک !
👥 سفارش زیر مجموعه شما <a href = 'tg://user?id=$fid'>$name</a> به مبلغ $Amount تومان تکمیل شد و مقدار $gifi پورسانت برای شما واریز شد";
                break;
            case 'price_info':
                $t = "👈 لطفا دسته بندی خود مورد نظر خود را انتخاب کنید.

💵 قیمت ها بر حسب 1000 عدد و به تومان میباشد.";
                break;
            case 'cancel_order':
                $t = "❌ سفارش لغو شد.";
                break;
            case 'off_buy':
                $t = "❌ بخش خرید موقتا غیرفعال میباشد.";
                break;
            case 'off_product':
                $t = "❌ این محصول موقتا غیرفعال شده است.";
                break;
            case 'shop1':
                $t = "👈 دسته بندی مورد نظر خود را انتخاب کنید.";
                break;
            case 'shop2':
            case 'shop3':
                $category = is_array($data) ? implode(' › ', $data) : json_decode($data);
                $t = "👈 دسته انتخابی : $category\n👈 یک گزینه انتخاب کنید :";
                break;
            case 'shop_justkey':
                $t = "❌ لطفا از دکمه های ربات استفاده کنید.";
                break;

            case 'shop4':
                $product = $data[0];
                $product_name = json_decode($product['name']);
                $ca = getCategoryHierarchy($product['category_id']);
                $price = nformat((float) $data[1]);
                $price_once = nformat((float) $data[2]);
                $how_much = number_format((float) $data[3]);
                $min = number_format($product['min']);
                $max = number_format($product['max']);
                $info = $product['info'];
                if ($info != null) {
                    $info = "\n📝 توضیحات : \n $info";
                } else {
                    $info = null;
                }
                
                $pone = ($product['type'] == 'package') ? '(به ازای 1 عدد)' : '(به ازای 1000 عدد)';

                $t = "✅ سرویس انتخابی شما : {$product_name}
📱 دسته بندی :
{$ca} {$info}
ــ ـ ــ  ــ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ
💸 قیمت $pone : {$price} تومان | قیمت هر عدد : $price_once تومان
⬇️ حداقل : {$min} | ⬆️ حداکثر : {$max}

✔️ شما با موجودی فعلی خود میتوانید $how_much عدد سفارش دهید.

👈 تعداد مورد نظر خود را از بازه {$min} تا {$max} ارسال کنید";

                break;
            case 'shop4_comments':
                $product = $data[0];
                $product_name = json_decode($product['name']);
                $ca = getCategoryHierarchy($product['category_id']);
                $price = nformat((float) $data[1]);
                $price_once = nformat((float) $data[2]);
                $min = $data[3];
                $max = $data[4];
                $info = $product['info'];
                if ($info != null) {
                    $info = "\n📝 توضیحات : \n $info";
                } else {
                    $info = null;
                }

                $t = "✅ سرویس انتخابی شما : {$product_name}
📱 دسته بندی :
{$ca} {$info}
ــ ـ ــ  ــ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ
💸 قیمت هر کامنت : {$price_once} تومان
⬇️ حداقل : {$min} کامنت | ⬆️ حداکثر : {$max} کامنت

💬 لطفاً کامنت‌های مورد نظر خود را ارسال کنید:
📝 هر خط یک کامنت جداگانه محسوب می‌شود
🔢 تعداد کامنت‌ها = تعداد سفارش شما";

                break;
            case 'shop4_direct_link':
                $product = $data[0];
                $product_name = json_decode($product['name']);
                $ca = getCategoryHierarchy($product['category_id']);
                $price = nformat((float) $data[1]);
                $price_once = nformat((float) $data[2]);
                $link_text = $data[3];
                $info = $product['info'];
                if ($info != null) {
                    $info = "\n📝 توضیحات : \n $info";
                } else {
                    $info = null;
                }

                $t = "✅ سرویس انتخابی شما : {$product_name}
📱 دسته بندی :
{$ca} {$info}
ــ ـ ــ  ــ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ
💸 قیمت : {$price_once} تومان (1 عدد)

👈 {$link_text}";

                break;
            case 'shop4_comments_simple':
                $comment_count = $data[0];
                $price_once = nformat((float) $data[1]);
                $total_price = nformat((float) $data[2]);
                $link_text = $data[3];

                $t = "💬 تعداد کامنت‌ها : {$comment_count} عدد
💸 قیمت هر کامنت : {$price_once} تومان
💰 قیمت کل : {$total_price} تومان

👈 {$link_text}";

                break;
            case 'shop4_comments_link':
                $product = $data[0];
                $product_name = json_decode($product['name']);
                $ca = getCategoryHierarchy($product['category_id']);
                $total_price = nformat((float) $data[1]);
                $price_once = nformat((float) $data[2]);
                $comment_count = $data[3];
                $link_text = $data[4];
                $info = $product['info'];
                if ($info != null) {
                    $info = "\n📝 توضیحات : \n $info";
                } else {
                    $info = null;
                }

                $t = "✅ سرویس انتخابی شما : {$product_name}
📱 دسته بندی :
{$ca} {$info}
ــ ـ ــ  ــ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ
💬 تعداد کامنت‌ها : {$comment_count} عدد
💸 قیمت هر کامنت : {$price_once} تومان
💰 قیمت کل : {$total_price} تومان

👈 {$link_text}";

                break;
            case 'price_info_products':
                $product = $data[0];
                $product_name = json_decode($product['name']);
                $category_names = getCategoryHierarchy($product['category_id']);
                $price = nformat((float) $data[1]);
                $price_once = nformat((float) $data[2]);
                $how_much = number_format((float) $data[3]);
                $min = number_format($product['min']);
                $max = number_format($product['max']);
                $pone = ($product['type'] == 'package') ? '(به ازای 1 عدد)' : '(به ازای 1000 عدد)';

                $t = "✅ سرویس انتخابی شما : {$product_name}
📱 دسته بندی : \n{$category_names}
‌‌‌‌ـ ـ ــ  ــ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـ ــ ـــ ـ ــ ـ ــ ـ
💸 قیمت $pone : {$price} تومان | قیمت هر عدد : $price_once تومان
⬇️ حداقل : {$min} | ⬆️ حداکثر : {$max}

✔️ شما با موجودی فعلی خود میتوانید $how_much عدد سفارش دهید.";

                break;
            case 'low_balance':
                $balance_required = nformat($data);
                $t = "❌ موجودی کیف پولت کافی نیست. " . $this->text('wallet_top_up') . "\n\nمبلغ سفارش: {$balance_required} تومان";
                break;
            case 'shop_range':
                $min = $data[0];
                $max = $data[1];
                $t = "❌ خطا، لطفا عدد ارسالی خود را بین بازه {$min} تا {$max} ارسال کنید.";
                break;
            case 'shop5':
                $product = $data[0];
                $product_name = json_decode($product['name']);
                $count = $data[1];
                $link = escapeHtml((string) $data[2]);
                $price = nformat((float) $data[3]);
                $comments = isset($data[4]) ? $data[4] : null;
                # purchase code: ['code', 'discount', 'final']
                $discount = $data[5] ?? null;
                $price_text = "💸 قیمت فاکتور : {$price} تومان";
                if ($discount) {
                    $code = escapeHtml((string) $discount['code']);
                    $off = nformat($discount['discount']);
                    $final = nformat($discount['final']);
                    $price_text = "💸 قیمت فاکتور : <s>{$price}</s> تومان
🎟 کد تخفیف : <code>{$code}</code> ( {$off} تومان تخفیف )
✅ مبلغ قابل پرداخت : {$final} تومان";
                }

                $comments_text = "";
                if (!empty($comments) && is_array($comments)) {
                    $comments_text = "\n💬 کامنت‌های شما:\n";
                    foreach ($comments as $index => $comment) {
                        $comment_number = $index + 1;
                        $comments_text .= "   {$comment_number}. {$comment}\n";
                    }
                }
                
                $t = "✅ اطلاعات زیر را بررسی کرده و درصورت صحیح بودن تایید کنید.

🔰 نوع سفارش : {$product_name}
💠 تعداد : {$count}
🔗 اطلاعات سفارش : {$link}
{$price_text}{$comments_text}

👈 درصورت تایید کردن سفارش امکان لغو سفارش وجود ندارد.";
                break;
            case 'order_code_input':
                $t = "🎟 کد تخفیف خود را ارسال کنید:";
                break;
            case 'order_code_disabled':
                $t = '❌ استفاده از کد تخفیف خرید در حال حاضر غیرفعال است.';
                break;
            case 'order_code_wrong':
                $t = "❌ کد تخفیف ارسالی نامعتبر میباشد.";
                break;
            case 'order_code_wrong_scope':
                $t = '❌ این کد تخفیف برای این محصول معتبر نیست.';
                break;
            case 'order_code_not_started':
                $t = "⏳ زمان استفاده از این کد تخفیف هنوز شروع نشده است.";
                break;
            case 'order_code_expired':
                $t = "⌛️ مهلت استفاده از این کد تخفیف به پایان رسیده است.";
                break;
            case 'order_code_finished':
                $t = "🔚 ظرفیت استفاده از این کد تخفیف تمام شده است.";
                break;
            case 'order_code_used':
                $t = "❌ شما قبلاً از این کد تخفیف استفاده کرده‌اید.";
                break;
            case 'order_code_zero':
                $t = "❌ این کد تخفیف روی این فاکتور تخفیفی ندارد.";
                break;
            case 'order_code_failed':
                $t = "❌ این کد تخفیف دیگر قابل استفاده نیست؛ فاکتور بدون کد تخفیف نمایش داده شد.";
                break;
            case 'shop_just_en':
                $t = "❌ لطفاً فقط از زبان انگلیسی استفاده کنید.";
                break;
            case 'link_pattern_mismatch':
                $t = '❌ ورودی با قالب لینک این محصول مطابقت ندارد.';
                if ($data) {
                    $t .= "\n\n" . $data;
                }
                break;
            case 'order_receipt_ok':
                $link = escapeHtml((string) $data[0]);
                $count = $data[1];
                $price = nformat((float) $data[2]);
                $code = $data[3];
                $product_name = escapeHtml((string) $data[4]);
                $date = jdate('Y/m/d - H:i:s', $data[5] ?? '');
                $discount = $data[6] ?? null;
                $price_text = $discount ? order_discount_receipt_text($discount) : "💸 مبلغ سفارش : {$price} تومان";
                $t = "✅ سفارش شما با موفقیت ثبت شد !

🔰 نوع سفارش : {$product_name}
💠 تعداد : {$count}
🔗 اطلاعات سفارش : {$link}
{$price_text}
🔍 کد پیگیری شما : {$code}
⏳ زمان ثبت : {$date}

✳️ انجام سفارشات زمان بر میباشد، پس لطفاً تا انجام سفارش صبور باشید.";
                break;
            case 'error_order':
                $t = "❌ با عرض پوزش، مشکلی پیش آمد لطفا مجددا تلاش فرمایید.";
                break;
            case 'not_product':
                $t = "❌ محصول مورد نظر شما موقتا غیرفعال میباشد.";
                break;
            case 'order_go':
                $order_info = $data[0];
                $code = type_text($order_info['id'], 'c');
                $channel = channel_tag($data[1]);
                $channel_line = $channel !== '' ? "📣 | {$channel}\n" : '';
                $time = jdate('H:i:s', $order_info['notice_at'] ?? '');
                $date = jdate('Y/m/d', $order_info['notice_at'] ?? '');

                $t = "♻️ سفارش شما با کد پیگیری {$code} در تاریخ {$date} و ساعت {$time} تایید شد و به زودی انجام میشود !

👈 لطفا تا زمان انجام سفارش خود صبور باشید.

{$channel_line}🤖 | @{$idbot}";

                break;
            case 'order_confirmation':
                $order_info = $data[0];
                $discount_text = order_discount_receipt_text($order_info['discount'] ?? null);
                $discount_text = $discount_text !== '' ? $discount_text . "\n\n" : '';
                $code = type_text($order_info['id'], 'c');
                $channel = channel_tag($data[1]);
                $channel_line = $channel !== '' ? "📣 | {$channel}\n" : '';
                $time = jdate('H:i:s', $order_info['notice_at'] ?? '');
                $date = jdate('Y/m/d', $order_info['notice_at'] ?? '');

                $t = "✅  سفارش شما با کد پیگیری {$code} در تاریخ {$date} و ساعت {$time} با موفقیت تکمیل شد !

{$discount_text}{$channel_line}🤖 | @{$idbot}";

                break;
            case 'order_cancel':
                $order_info = $data[0];
                $discount_text = order_discount_receipt_text($order_info['discount'] ?? null);
                $discount_text = $discount_text !== '' ? $discount_text . "\n\n" : '';
                $code = type_text($order_info['id'], 'c');
                $refund_line = '';
                if (num_calc($order_info['price']) > 0) {
                    $amount = nformat($order_info['price']);
                    $refund_line = "👈 مبلغ {$amount} تومان به حساب شما عودت داده شد.\n\n";
                }
                $channel = channel_tag($data[1]);
                $channel_line = $channel !== '' ? "📣 | {$channel}\n" : '';
                $time = jdate('H:i:s', $order_info['notice_at'] ?? '');
                $date = jdate('Y/m/d', $order_info['notice_at'] ?? '');

                $t = "❌  سفارش شما با کد پیگیری {$code} در تاریخ {$date} و ساعت {$time} بررسی شد و بنا به دلایلی لغو شد!

{$discount_text}{$refund_line}{$channel_line}🤖 | @{$idbot}";

                break;
            case 'order_partial':
                $order_info = $data[0];
                $discount_text = order_discount_receipt_text($order_info['discount'] ?? null);
                $discount_text = $discount_text !== '' ? $discount_text . "\n\n" : '';
                $code = type_text($order_info['id'], 'c');
                $back = nformat($data[1]);
                $channel = channel_tag($data[2]);
                $channel_line = $channel !== '' ? "📣 | {$channel}\n" : '';
                $time = jdate('H:i:s', $order_info['notice_at'] ?? '');
                $date = jdate('Y/m/d', $order_info['notice_at'] ?? '');

                $t = "✳️ سفارش شما با کد پیگیری {$code} در تاریخ {$date} و ساعت {$time} بررسی شد و بنا به دلایلی کامل انجام نشد!

{$discount_text}👈 مبلغ {$back} تومان بابت باقی مانده سفارش به حساب شما عودت داده شد.

{$channel_line}🤖 | @{$idbot}.";

                break;
            case 'not_category':
                $t = '❌ محصولی برای نمایش وجود ندارد.';
                break;
            case 'fast_order_int':
                $t = "✅ لطفا برای ثبت سفارش سریع فقط عدد محصول را ارسال کنید.";
                break;
            case 'result_order_inline':
                $status = is_array($data) ? $data['status'] : $data;
                $t = 'وضعیت سفارش: ' . user_order_status_label($status);
                break;
            case 'fast_order_help':
                $t = "\n✅ با کلیک بر روی هر محصول میتوانید مشخصات آن محصول را مشاهده کنید.\n• برای سفارش سریع هر محصول میتوانید عدد آن را ارسال کنید.";
                break;
            case 'inline_order_info':
                $price = nformat((float) $data[0]);
                $min = $data[1];
                $max = $data[2];
                $id = $data[3];

                $t = "💸 قیمت : $price تومان
⬇️ حداقل : $min | ⬆️ حداکثر : $max ⚡️ سفارش سریع : $id";
                break;
            case 'move_balance':
                $min = nformat($data['0']);
                $balance = nformat($data['1']);
                $t = "💰 در این بخش میتوانید موجودی داخل ربات را برای بقیه کاربران منتقل کنید.\n⚠️ توجه : حتما هردو کاربر باید عضو ربات باشند.\n لطفا ایدی عددی کاربر مقصد را وارد کنید :

💰 حداقل مبلغ برای انتقال : {$min} تومان
💰 موجودی فعلی شما : {$balance}";
                break;
            case 'min_move_balance':
                $min = nformat($data);
                $t = "❌ حداقل موجودی برای انتقال {$min} تومان میباشد.";
                break;
            case 'off_move_balance':
                $t = "❌ این بخش غیرفعال میباشد.";
                break;
            case 'off_charge_code':
                $t = "❌ این بخش غیرفعال میباشد.";
                break;
            case 'error_offline_payment':
                $t = "❌ خطایی در ثبت فیش واریزی رخ داد، لطفاً دوباره تلاش کنید.";
                break;
            case 'error_processing':
                $t = "❌ خطایی رخ داد، لطفاً دوباره تلاش کنید.";
                break;
            case 'link_text':
                $t = $data;
                break;
            case 'not_found':
                $t = "❌ درخواست مورد نظر شما یافت نشد !";
                break;
            case 'card_be_card':
                $t = $data;
                break;
            case 'back_pay':
                $t = $data;
                break;
            case 'error_getway':
                $t = "❗️ لطفاً مجدداً از ربات لینک پرداخت دریافت کنید.";
                break;
            case 'move_balance_1':
                $t = "💰 مقدار موجودی برای انتقال را وارد کنید :";
                break;
            case 'move_balance_int':
                $t = "❌ لطفا فقط عدد وارد کنید.";
                break;
            case 'move_balance_not_found':
                $t = "❌ کاربر مورد نظر شما یافت نشد و عضو ربات نمیباشد !";
                break;
            case 'move_balance_2':
                $name = type_text($data['0'], 'm', $data['1']);
                $amount = nformat((float) $data['2']);
                $t = "⁉️ آیا انتقال $amount تومان به کاربر $name را تایید میکنید؟";
                break;
            case 'move_balance_int_2':
                $t = "❌ لطفا فقط عدد ارسال کنید.";
                break;
            case 'move_balance_not_enough':
                $min = nformat($data['0']);
                $max = nformat($data['1']);
                $t = "⭕️ مبلغ انتقال میبایست بین $min تومان الی $max تومان باشد.";
                break;
            case 'ok_move_balance':
                $t = "✅ با موفقیت انجام شد.";
                break;
            case 'receive_balance':
                $k = nformat($data['0']);
                $id = $data['1'];
                $t = "🔰 مقدار $k تومان از طرف کاربر $id برای شما واریز شد.";
                break;
            case 'charge_code_input':
                $t = "🎁 کد شارژ را وارد کنید :";
                break;
            case 'ok_charge_code':
                $amount = nformat($data);
                $t = "💎 کد شارژ به مقدار $amount با موفقیت ثبت شد !";
                break;
            case 'wrong_charge_code':
                $t = "❌ کد ارسالی اشتباه است !";
                break;
            case 'already_charge_code':
                $t = "❌ شما قبلا از این کد استفاده کرده اید.";
                break;
            case 'payment_offline':
                $min = nformat((float) $data[0]);
                $max = nformat((float) $data[1]);
                $t = "👈 لطفا مبلغ مورد نظر خود را از $min تومان الی $max تومان وارد کنید :";
                break;
            case 'payment_offline_int':
                $t = "❌ لطفا فقط عدد وارد کنید.";
                break;
            case 'amount_deposit_wrong':
                $min = nformat((float) $data[0]);
                $max = nformat((float) $data[1]);
                $t = "❌ لطفا عددی از بازه $min تومان الی {$max} تومان وارد کنید.";
                break;
            case 'send_receipt_photo':
                $amount = nformat(is_array($data) ? $data[0] : $data);
                $bank_amount = is_array($data) ? $data[1] : null;
                $bank_line = $bank_amount !== null
                    ? "\n💳 مبلغ انتقال بانکی: " . nformat($bank_amount, 0) . ' تومان'
                    : '';
                $t = "💰 مبلغ شارژ کیف پول شما {$amount} تومان است.{$bank_line}
📸 لطفا عکس فیش واریزی خود را ارسال کنید :";
                break;
            case 'ok_offline_payment':
                $t = "✅ فیش واریزی شما با موفقیت ارسال شد.
👈 نتیجه درخواست شما به زودی اعلام میشود.
کد پیگیری : $data";
                break;
            case 'crypto_payment_amount':
                $min = nformat((float) $data[0]);
                $max = nformat((float) $data[1]);
                $t = "👈 لطفا مبلغ مورد نظر خود را از $min تومان الی $max تومان وارد کنید :";
                break;
            case 'off_crypto_payment':
                $t = "❌ پرداخت ارز دیجیتال موقتا غیرفعال میباشد.";
                break;
            case 'starz_payment_amount':
                $min = $data[0];
                $max = $data[1];
                $price = nformat($data[2]);
                $t = "⭐️ لطفا تعداد استارز مورد نظر خود را وارد کنید:

📊 محدوده مجاز: $min تا $max استارز
💰 نرخ تبدیل: هر استارز = $price تومان

💡 مثال: اگر $min استارز وارد کنید، " . nformat(num_calc($min) * num_calc($data[2])) . " تومان به حساب شما اضافه می‌شود.";
                break;
            case 'starz_payment_help':
                $t = "پس از پرداخت ، حساب شما بصورت خودکار شارژ خواهد شد";
                break;
            case 'starz_amount_wrong':
                $min = $data[0];
                $max = $data[1];
                $t = "❌ تعداد استارز نامعتبر!

📊 لطفاً عددی بین $min تا $max استارز وارد کنید.";
                break;
            case 'starz_payment_ok':
                $starz_amount = $data[0];
                $irt_amount = nformat($data[1]);
                $user = $data[2];
                $old_balance = $user['balance'];
                $new_balance = nformat(num_calc($old_balance) + num_calc($data[1]));
                $old_balance = nformat($old_balance);
                $date = jdate('Y/m/d - H:i:s');
                $t = "✅ پرداخت شما با موفقیت انجام شد !
💠 مقدار استارز پرداختی : $starz_amount
💰 مبلغ شارژ شده به تومان : $irt_amount
💰 موجودی قبلی شما : $old_balance تومان
💰 موجودی جدید شما : $new_balance تومان
⏳ زمان پرداخت : $date

با تشکر از اعتماد شما 🌹";
                break;
            case 'off_starz_payment':
                $t = "❌ پرداخت با استارز موقتا غیرفعال میباشد.";
                break;
        }
        return $t;
    }
}
