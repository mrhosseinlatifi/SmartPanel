<?php

function bot_schema(): array
{
    return [
        'admins' => [
            'user_id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
            ],
            'step' => [
                'TEXT',
            ],
            'data' => [
                'TEXT',
            ],
            'access' => [
                'TEXT',
            ],
        ],

        'apis' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'smart_panel' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'name' => [
                'TEXT',
            ],
            'api_url' => [
                'TEXT',
            ],
            'api_key' => [
                'TEXT',
            ],
            'status' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'multi' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
        ],

        'categories' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'name' => [
                'varchar(2048)',
            ],
            'category_id' => [
                'INT',
                'NULL',
                'DEFAULT NULL',
            ],
            'status' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'ordering' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'INDEX idx_parent (category_id, status)',
        ],

        'category_settings' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'category_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'setting_key' => [
                'VARCHAR(64)',
                'NOT NULL',
            ],
            'setting_value' => [
                'TEXT',
                'NULL',
            ],
            'UNIQUE KEY category_setting (category_id, setting_key)',
        ],

        'product_settings' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'product_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'setting_key' => [
                'VARCHAR(64)',
                'NOT NULL',
            ],
            'setting_value' => [
                'TEXT',
                'NULL',
            ],
            'UNIQUE KEY product_setting (product_id, setting_key)',
        ],

        'user_settings' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'user_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'setting_key' => [
                'VARCHAR(64)',
                'NOT NULL',
            ],
            'setting_value' => [
                'TEXT',
                'NULL',
            ],
            'UNIQUE KEY user_setting (user_id, setting_key)',
        ],

        'auto_updates' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'api_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'status' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'interval_min' => [
                'INT',
                'NOT NULL',
                'DEFAULT 60',
            ],
            'settings' => [
                'TEXT',
                'NULL',
            ],
            'last_run' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'fails' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'last_result' => [
                'TEXT',
                'NULL',
            ],
            'UNIQUE KEY auto_update_api (api_id)',
        ],

        'admin_logs' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'admin_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'action' => [
                'VARCHAR(80)',
                'NOT NULL',
            ],
            'target' => [
                'VARCHAR(120)',
                'NULL',
            ],
            'details' => [
                'TEXT',
                'NULL',
            ],
            'created_at' => [
                'BIGINT',
                'NOT NULL',
            ],
            'INDEX idx_admin (admin_id, id)',
            'INDEX idx_action (action, id)',
            'INDEX idx_created (created_at)',
        ],

        'bot_groups' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'chat_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'title' => [
                'VARCHAR(255)',
                'NULL',
            ],
            'type' => [
                'VARCHAR(20)',
                'NOT NULL',
                "DEFAULT 'supergroup'",
            ],
            'is_forum' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'added_by' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'added_at' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'UNIQUE KEY bot_group_chat (chat_id)',
        ],

        'gift_code' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'status' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'type' => [
                'VARCHAR(200)',
                'NOT NULL',
            ],
            'count' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'amount' => [
                'TEXT',
            ],
            'code' => [
                'VARCHAR(200)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'max_amount' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'ids' => [
                'TEXT',
                'NULL',
            ],
            'once' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'used' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'start_date' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'end_date' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'INDEX idx_code (code(64))',
        ],

        'gift_code_users' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'gift_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'user_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'date' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'UNIQUE KEY gift_user (gift_id, user_id)',
        ],

        'jobs' => [
            'id' => [
                'INT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'step' => [
                'TEXT',
            ],
            'info' => [
                'TEXT',
            ],
            'user' => [
                'BIGINT',
                'NOT NULL',
            ],
            'admin' => [
                'BIGINT',
                'NOT NULL',
            ],
            'lock_job' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'paused' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'last_job' => [
                'BIGINT',
                'NOT NULL',
            ],
        ],

        'orders' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT'
            ],
            'status' => [
                'VARCHAR(200)',
                'NOT NULL',
            ],
            'user_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'price' => [
                'decimal(30,10)',
                'NOT NULL',
            ],
            'count' => [
                'INT',
                'NOT NULL',
            ],
            'product' => [
                'TEXT',
            ],
            'link' => [
                'TEXT',
            ],
            'date' => [
                'BIGINT',
                'NOT NULL',
            ],
            'api' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 'noapi'",
            ],
            'code_api' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 0",
            ],
            'last_checked_at' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'dispatch_attempts' => ['TINYINT', 'NOT NULL', 'DEFAULT 0'],
            'dispatch_next_at' => ['BIGINT', 'NOT NULL', 'DEFAULT 0'],
            'dispatch_claimed_at' => ['BIGINT', 'NOT NULL', 'DEFAULT 0'],
            'sent_at' => ['BIGINT', 'NULL', 'DEFAULT NULL'],
            'closed_at' => ['BIGINT', 'NULL', 'DEFAULT NULL'],
            'refund_amount' => ['DECIMAL(30,10)', 'NULL', 'DEFAULT NULL'],
            'provider_result' => ['TEXT'],
            'receipt_messages' => ['TEXT'],
            'notice_pending' => ['TINYINT', 'NOT NULL', 'DEFAULT 0'],
            'notice_next_at' => ['BIGINT', 'NOT NULL', 'DEFAULT 0'],
            'revision' => ['BIGINT', 'NOT NULL', 'DEFAULT 0'],
            'extra_data' => [
                'TEXT',
            ],
            'cost' => [
                'decimal(30,10)',
                'NULL',
                'DEFAULT NULL',
            ],
            'product_id' => [
                'BIGINT',
                'NULL',
                'DEFAULT NULL',
            ],
            'INDEX idx_user (user_id, id)',
            'INDEX idx_status (status, id)',
            'INDEX idx_status_check (status, last_checked_at, id)',
            'INDEX idx_code_api (code_api(64))',
            'INDEX idx_date (date)',
            'INDEX idx_product (product_id)',
            'INDEX idx_dispatch_due (status, dispatch_next_at, id)',
            'INDEX idx_order_notice (notice_pending, notice_next_at, id)',
        ],

        'pattern' => [
            'id' => [
                'INT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT'
            ],
            'type' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 'default'",
            ],
            'pattern' => [
                'TEXT',
            ],
            'text' => [
                'TEXT',
            ],
        ],

        'payment_gateways' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'name' => [
                'VARCHAR(500)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'code' => [
                'VARCHAR(500)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'file' => [
                'VARCHAR(500)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'type' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 'IRT'",
            ],
            'status' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'ip' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'data' => [
                'TEXT',
            ],
        ],

        'products' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'category_id' => [
                'BIGINT',
                'NOT NULL',
            ],
            'name' => [
                'VARCHAR(2048)',
                'NOT NULL',
            ],
            'price' => [
                'decimal(30,10)',
                'NOT NULL',
                "DEFAULT 0",
            ],
            'min' => [
                'BIGINT',
                'NOT NULL',
                "DEFAULT 1",
            ],
            'max' => [
                'BIGINT',
                'NOT NULL',
                "DEFAULT 1",
            ],
            'info' => [
                'text',
            ],
            'api' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 'noapi'",
            ],
            'service' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 0",
            ],
            'type' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 'default'",
            ],
            'pattern' => [
                'VARCHAR(500)',
                'NOT NULL',
                "DEFAULT 'default'",
            ],
            'status' => [
                'INT(1)',
                'NOT NULL',
                "DEFAULT 1",
            ],
            'discount' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'confirm' => [
                'INT(1)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'ordering' => [
                'INT',
                'NOT NULL',
                'DEFAULT 1',
            ],
            'price_usd' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'cost_price' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'cost_amount' => ['decimal(30,10)', 'NULL', 'DEFAULT NULL'],
            'cost_currency' => ['VARCHAR(3)', 'NULL', 'DEFAULT NULL'],
            'is_usd' => [
                'TINYINT(1)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'is_pin' => [
                'TINYINT(1)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'INDEX idx_cat (category_id, status, ordering)',
        ],

        'setting_options' => [
            'id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'option_key' => [
                'TEXT',
            ],
            'option_value' => [
                'TEXT',
            ],
            'INDEX idx_option_key (option_key(191))',
        ],

        'transactions' => [
            'id' => [
                'INT',
                'NOT NULL',
                'PRIMARY KEY',
                'AUTO_INCREMENT',
            ],
            'user_id' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'status' => [
                'INT(1)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'type' => [
                'VARCHAR(200)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'amount' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'data' => [
                'TEXT',
            ],
            'date' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            's_date' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'tracking_code' => [
                'varchar(1024)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'getway' => [
                'varchar(1024)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'INDEX idx_tracking_code (tracking_code(191))',
            'INDEX idx_user_type (user_id, type, id)',
            'INDEX idx_daily (user_id, type, status, date)',
            'INDEX idx_transaction_type_date (type, date)',
        ],

        'users_information' => [
            'user_id' => [
                'BIGINT',
                'NOT NULL',
                'PRIMARY KEY',
            ],
            'step' => [
                'TEXT',
            ],
            'balance' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'number' => [
                'VARCHAR(200)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'payment_card' => [
                'VARCHAR(200)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'link' => [
                'TEXT',
            ],
            'data' => [
                'TEXT',
            ],
            'type' => [
                'VARCHAR(100)',
                'NOT NULL',
                "DEFAULT 'default'",
            ],
            'number_order' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'amount_paid' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'amount_spent' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'referral_id' => [
                'VARCHAR(512)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'referral' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'gift_referral' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'gift_payment' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'gift' => [
                'decimal(30,10)',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'ticket' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'block' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'block_bot' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            # time of the last message (+ the anti spam delay), negative = spam block; also used to count the active users
            'last_msg' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'discount' => [
                'INT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'join_date' => [
                'BIGINT',
                'NOT NULL',
                'DEFAULT 0',
            ],
            'INDEX idx_block (block, block_bot)',
            'INDEX idx_join (join_date)',
            'INDEX idx_last_msg (last_msg)',
            'INDEX idx_number (number(32))',
            'INDEX idx_referral (referral_id(32))',
        ],
    ];
}

function bot_table_options(string $table): array
{
    $options = ['ENGINE' => 'InnoDB', 'CHARSET' => 'utf8mb4'];
    if ($table === 'orders' || $table === 'transactions') {
        $options['AUTO_INCREMENT'] = 1000;
    }
    return $options;
}

function bot_options(): array
{
    $settings = [
        'display_category' => ['row' => [1], 'page' => 30, 'sort' => 'ASC', 'sort_by' => 'ordering'],
        'display_sub_category' => ['row' => [1], 'page' => 15, 'sort' => 'ASC', 'sort_by' => 'ordering'],
        'display_products' => ['row' => [2], 'page' => 15, 'sort' => 'ASC', 'sort_by' => 'price'],
        'section_status' => [
            'main' => array_fill_keys(['bot', 'buy', 'payment', 'member', 'free', 'support'], 0),
            'free' => array_fill_keys(['number', 'sms', 'gift_payment', 'gift_referral', 'gift_start', 'withdraw_balance', 'change_gift_balance', 'gift_order'], 0),
            'payment' => array_fill_keys(['number', 'sms', 'offline_payment', 'verify_card', 'move_balance', 'online_payment', 'authentication', 'gift_code', 'gift_charge','crypto_payment','starz_payment', 'offline_verify'], 0),
            'buy' => ['order_msg' => 0, 'order_code' => 1]
        ]
    ];
    $settings['section_status']['main']['bot'] = 1;
    $settings['section_status']['free']['gift_payment_charge'] = 1;
    foreach (['gift_src_iran', 'gift_src_crypto', 'gift_src_starz', 'gift_src_card'] as $gift_source) {
        $settings['section_status']['free'][$gift_source] = 1;
    }
    $settings['section_status']['payment']['online_payment'] = 1;

    $staticSettings = [
        'text_start' => 'سلام خوش آمدید',
        'number_float' => 0,
        'last_cron_send' => 0,
        'last_cron_orders' => 0,
        'cron_auto_last' => 0,
        'version' => '9.3',
        'sall' => 50,
        'fall' => 30,
        'DIFF_TIME' => 0,
        'ticket' => 3,
        'from_number' => 0,
        'pas_sms' => 0,
        'user_sms' => 0,
        'ptid_ref' => 0,
        'ptid_payment' => 0,
        's_spam' => 0.1,
        's_block' => 30,
        'limit' => 300,
        'limit_multi' => 100,
        'multi_check_rounds' => 3,
        'single_check_rounds' => 1,
        'order_check_interval_min' => 5,
        'add_order_rounds' => 1,
        'order_unknown_days' => 30,
        'min_deposit' => 1000,
        'max_deposit' => 500000,
        'min_crypto_deposit' => 10000,
        'max_crypto_deposit' => 1000000,
        'min_move_balance' => 1000,
        'min_kyc' => 100000,
        'daily_limit' => 400000,
        'channel_main' => 0,
        'channel_lock' => 0,
        'join_cache_ttl' => 300,
        'channel_transaction' => 0,
        'channel_payment_offline' => 0,
        'channel_ads' => 0,
        'channel_order_api' => 0,
        'channel_order_noapi' => 0,
        'channel_support' => 0,
        'channel_kyc' => 0,
        'channel_gift_transaction' => 0,
        'channel_errors' => 0,
        'kyc_media' => 'photo',
        'baner_tx' => "🤖 ربات خدمات مجازی (رایگان؛پولی)\n	🔰 تو این ربات میتونید تمامی خدمات شبکه های اجتماعی مثل؛فالوور، ممبر، لایک، کامنت، ویو، و... رو دریافت کنید، اونهم به صورت رایگان!\n\n	👇🏻 همین الان وارد این ربات فوق العاده شو",
        'gift_referral' => 1000,
        'gift_payment_charge_percent' => 5,
        'gift_payment_charge_max' => 0,
        'gift_order_percent' => 5,
        'gift_order_max' => 0,
        'gift_start' => 5000,
        'min_payment_gift' => 10000,
        'min_move_gift' => 5000,
        'p2p' => '💳 درصورتی که امکان خرید به صورت آنلاین و با رمز دوم ندارید میتوانید پرداخت را آفلاین انجام دهید ! برای راهنمایی بیشتر به پشتیبانی مراجعه کنید.',
        'text_payment' => 'درصورت پرداخت موفق حساب شما به صورت خودکار شارژ میشود.',
        'text_payment_crypto' => 'پس از تأیید تراکنش ارز دیجیتال، حساب شما به صورت خودکار شارژ خواهد شد.',
        'text_order' => 'ممنون از اعتما شما. به منوی اصلی بازگشتید',
        'text_kyc' => "دوست عزیز به دلیل بالا بودن مبلغ واریزی و امنیت بیشتر و جلوگیری از پرداخت های فیشینگ میبایست یک کارت را احراز کنید\n\nلطفا عکس یک کارت بانکی که قصد دارید تراکنش های خودتون را با آن کارت انجام بدید ارسال کنید داخل عکس میتوانید موارد امنیتی از جمله CVV2 ، تاریخ انقضاح را بپوشانید",
        'usd_rate' => 0,
        'last_order_page' => 10,
        'last_transactions_page' => 10,
        'cron_order_lock' => 0,
        'delay_time_sms' => 300,
        'starz_rate' => 1000,
        'min_starz_deposit' => 1,
        'max_starz_deposit' => 2500,
        'usd_rate_mode' => 'manual',
        'usd_rate_interval' => 60,
        'usd_rate_last_update' => 0,
        'starz_rate_usd' => 0,
        'auto_starz_rate' => 0,
        'payment_expiry_minutes' => 2880,
        'payment_link_min_remaining' => 600,
    ];


    foreach ($settings as $key => $value) {
        $staticSettings[$key] = json_encode($value, JSON_THROW_ON_ERROR);
    }
    return $staticSettings;
}
