<?php

function sendgrid_send_test_popular_digest() {
    $sendgrid_api_key = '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';
    $template_id = 'd-7768da920be44226b0ae485a86ca3b78';
    $recipient = 'alfgago@gmail.com';

    $cache_time = time();
    $url = 'https://www.larepublica.net/wp-json/republica/v1/popular-posts?limit=20&cache-time=' . $cache_time;

    $response = wp_remote_get($url);
    if (is_wp_error($response)) {
        error_log('[SendGrid] Error fetching articles: ' . $response->get_error_message());
        return false;
    }
    $body = wp_remote_retrieve_body($response);
    $json = json_decode($body, true);
    if (empty($json['data'])) {
        error_log('[SendGrid] No articles found in API response.');
        return false;
    }

    $articles = array_slice($json['data'], 0, 10);
    $sendgrid_articles = [];
    foreach ($articles as $a) {
        $sendgrid_articles[] = [
            'url'         => 'https://www.larepublica.net/noticia/' . $a['slug'],
            'title'       => sg_clean_text($a['title']),
            'excerpt'     => sg_clean_text($a['excerpt']),
            'image_url'   => $a['featured_image'] ?: $a['featured_full'],
            'image_right' => false,
        ];
    }

    $data = [
        'subject'  => 'Top MÁS LEÍDAS',
        'date'     => date('Y-m-d'),
        'articles' => $sendgrid_articles,
    ];

    $payload = [
        "personalizations" => [
            [
                "to" => [
                    ["email" => $recipient]
                ],
                "dynamic_template_data" => $data
            ]
        ],
        "from" => [
            "email" => "sac@larepublica.net",
            "name"  => "La República"
        ],
        "subject" => $data['subject'],
        "template_id" => $template_id
    ];

    $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $sendgrid_api_key",
        "Content-Type: application/json"
    ]);
    $response = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpcode !== 202) {
        error_log("[SendGrid Test] API error: HTTP $httpcode $response");
        return false;
    }
    error_log("[SendGrid Test] Popular digest sent to $recipient");
    return true;
}

function get_sendgrid_emails($sendgrid_api_key, $list_ids, $file_type = 'json') {
    // 1. Inicia export
    $post_url = 'https://api.sendgrid.com/v3/marketing/contacts/exports';
    $payload = [
        'list_ids' => $list_ids,
        'file_type' => $file_type,
    ];
    $ch = curl_init($post_url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $sendgrid_api_key",
        "Content-Type: application/json"
    ]);
    $result = curl_exec($ch);
    curl_close($ch);

    error_log("[SendGrid EXPORT] Export request response: $result");
    $data = json_decode($result, true);
    if (empty($data['id'])) {
        error_log("[SendGrid EXPORT] Export request failed.");
        return false;
    }
    $export_id = $data['id'];

    // 2. Poll status until export is ready (máximo 30 intentos, espera 2 segundos entre cada uno)
    $max_attempts = 30;
    $attempts = 0;
    $download_urls = [];
    do {
        sleep(2);
        $attempts++;
        $status_url = "https://api.sendgrid.com/v3/marketing/contacts/exports/{$export_id}";
        $ch = curl_init($status_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer $sendgrid_api_key",
            "Content-Type: application/json"
        ]);
        $status_result = curl_exec($ch);
        curl_close($ch);

        error_log("[SendGrid EXPORT] Status attempt $attempts: $status_result");
        $status_data = json_decode($status_result, true);

        if (!empty($status_data['urls'])) {
            $download_urls = $status_data['urls'];
            break;
        }
    } while ($attempts < $max_attempts);

    if (empty($download_urls)) {
        error_log("[SendGrid EXPORT] Export not ready after $max_attempts attempts.");
        return false;
    }

    // 3. Descargar y extraer emails desde NDJSON comprimido (.json.gzip)
    $emails = [];
    foreach ($download_urls as $file_url) {
        error_log("[SendGrid EXPORT] Downloading: $file_url");
        // Descarga temporal del archivo gzip
        $tmpfile = tempnam(sys_get_temp_dir(), 'sendgrid_export_') . '.json.gz';
        file_put_contents($tmpfile, file_get_contents($file_url));
        $gz = gzopen($tmpfile, 'r');
        if ($gz === false) {
            error_log("[SendGrid EXPORT] Failed to open gzip: $tmpfile");
            continue;
        }
        while (($line = gzgets($gz)) !== false) {
            $contact = json_decode($line, true);
            if (is_array($contact) && !empty($contact['email'])) {
                $emails[] = $contact['email'];
            }
        }
        gzclose($gz);
        unlink($tmpfile); // Limpia archivo temporal
    }

    $emails = array_values(array_unique($emails));
    error_log("[SendGrid EXPORT] Total emails exported: " . count($emails));
    return $emails;
}


function sendgrid_send_digest_to_emails($emails, $template_id, $dynamic_data, $sendgrid_api_key) {
    $chunks = array_chunk($emails, 500);
    foreach ($chunks as $batch) {
        $personalizations = [];
        foreach ($batch as $email) {
            // 1. Transient key per email
            $transient_key = 'sendgrid_digest_' . md5($email);

            // 2. Check transient. If set, skip this email.
            if (get_transient($transient_key)) {
                error_log("SendGrid: Skipping $email (already sent in last 2 hours)");
                continue;
            }

            // 3. Otherwise, add to batch and set transient
            $personalizations[] = [
                "to" => [["email" => $email]],
                "dynamic_template_data" => $dynamic_data
            ];

            // Set transient for 2 hours (7200 seconds)
            set_transient($transient_key, true, 2 * HOUR_IN_SECONDS);
        }

        if (empty($personalizations)) {
            continue; // Nothing to send in this batch
        }

        $payload = [
            "from" => [
                "email" => "sac@larepublica.net",
                "name"  => "La República"
            ],
            "template_id" => $template_id,
            "personalizations" => $personalizations
        ];

        $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer $sendgrid_api_key",
            "Content-Type: application/json"
        ]);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpcode !== 202) {
            error_log("SendGrid batch failed. HTTP $httpcode: $response");
        } else {
            error_log("SendGrid batch sent successfully to " . count($personalizations) . " users.");
        }
        sleep(1); // Optional: prevent SendGrid rate limits
    }
}

function sg_clean_text($s) {
    return html_entity_decode( wp_strip_all_tags( (string)$s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}


/**
 * Main function to run daily digest for all users in list(s)
 */
function sendgrid_send_daily_popular_digest() {
    $sendgrid_api_key = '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';
    $template_id = 'd-7768da920be44226b0ae485a86ca3b78';

    // List IDs - puedes dejar solo una o varias
    $list_ids = [
        '7e8bacd2-c12e-4835-b1e1-5caccf1fbc06',
        'eca84af0-fccf-467b-8b14-9b3b0b2f886e'
    ];

    // 1. Fetch articles (tu lógica original)
    $cache_time = time();
    $url = 'https://www.larepublica.net/wp-json/republica/v1/popular-posts?limit=20&sort=post_views_24h&cache-time=' . $cache_time;

    $response = wp_remote_get($url);
    if (is_wp_error($response)) {
        error_log('[SendGrid] Error fetching articles: ' . $response->get_error_message());
        return false;
    }
    $body = wp_remote_retrieve_body($response);
    $json = json_decode($body, true);
    if (empty($json['data'])) {
        error_log('[SendGrid] No articles found in API response.');
        return false;
    }

    $articles = array_slice($json['data'], 0, 10);
    $sendgrid_articles = [];
    foreach ($articles as $a) {
        $sendgrid_articles[] = [
            'url'         => 'https://www.larepublica.net/noticia/' . $a['slug'],
            'title'       => sg_clean_text($a['title']),
            'excerpt'     => sg_clean_text($a['excerpt']),
            'image_url'   => $a['featured_full'] ?: $a['featured_image'],
            'image_right' => false,
        ];
    }

    $dynamic_data = [
        'subject'  => 'Top MÁS LEÍDAS',
        'date'     => date('Y-m-d'),
        'articles' => $sendgrid_articles,
    ];

    // 2. Fetch emails from all lists
    $emails = get_sendgrid_emails($sendgrid_api_key, $list_ids);

    if (empty($emails)) {
        error_log("No se encontraron emails en la(s) lista(s).");
        return false;
    }

    error_log("[SendGrid Daily] Found " . count($emails) . " emails in lists " . implode(', ', $list_ids));

    // 3. Send in batches
    sendgrid_send_digest_to_emails($emails, $template_id, $dynamic_data, $sendgrid_api_key);

    error_log("[SendGrid Daily] Popular digest sent to all contacts in lists " . implode(', ', $list_ids));
    return true;
}

/**
 * Schedule the daily digest at 6am if not already scheduled.
 */

add_action('init', function() {
    if (!wp_next_scheduled('sendgrid_daily_digest_event')) {
        wp_schedule_event(strtotime('06:00:00'), 'daily', 'sendgrid_daily_digest_event');
    }
});
add_action('sendgrid_daily_digest_event', 'sendgrid_send_daily_popular_digest');


// Schedule daily cron on 'init'
add_filter('cron_schedules', function($schedules) {
    // Add a 'daily_3am' schedule: 1 day in seconds
    $schedules['daily_6am'] = [
        'interval' => 86400, // 24 hours in seconds
        'display'  => __('Once Daily at 6m')
    ];
    return $schedules;
});

// 2. Schedule for 3am if not already scheduled
add_action('init', function () {
    if (!wp_next_scheduled('send_daily_digest')) {
        // Calculate next 6am
        $now = current_time('timestamp');
        $tomorrow_6am = strtotime('tomorrow 6:00', $now);
        // If it's before 6am today, set for today 6am, else tomorrow 6am
        if ($now < strtotime('today 6:00', $now)) {
            $first_run = strtotime('today 6:00', $now);
        } else {
            $first_run = $tomorrow_6am;
        }
        wp_schedule_event($first_run, 'daily_6am', 'send_daily_digest');
    }
});
add_action('send_daily_digest', 'sendgrid_send_daily_popular_digest');