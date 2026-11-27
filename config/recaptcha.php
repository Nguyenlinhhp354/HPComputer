
<?php
// =====================================================
// HP COMPUTER
// FILE: config/recaptcha.php
// GOOGLE RECAPTCHA V2
// =====================================================

define(
    'RECAPTCHA_SITE_KEY',
    '6LdDvjEuAAAAAMg1NyJnW-729TLSqBpoIl7kAeNy'
);

define(
    'RECAPTCHA_SECRET_KEY',
    '6LdDvjEuAAAAAIb46kxHxM_IpmwTCVp39t7QTnPH'
);

// =====================================================
// XAC MINH GOOGLE RECAPTCHA
// =====================================================

function verifyGoogleRecaptcha(string $token): bool
{
    if ($token === '') {
        error_log('HPComputer reCAPTCHA: EMPTY_TOKEN');
        return false;
    }

    if (RECAPTCHA_SECRET_KEY === '') {
        error_log('HPComputer reCAPTCHA: EMPTY_SECRET_KEY');
        return false;
    }

    $url = 'https://www.google.com/recaptcha/api/siteverify';

    $postData = http_build_query([
        'secret' => RECAPTCHA_SECRET_KEY,
        'response' => $token
    ]);

    $response = false;

    // -------------------------------------------------
    // SU DUNG CURL
    // -------------------------------------------------

    if (function_exists('curl_init')) {

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $response = curl_exec($ch);

        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($response === false) {
            error_log(
                'HPComputer reCAPTCHA CURL_ERROR: ' . $curlError
            );
            return false;
        }

        if ($httpCode !== 200) {
            error_log(
                'HPComputer reCAPTCHA HTTP_ERROR: ' . $httpCode
            );
            return false;
        }

    } else {

        // -------------------------------------------------
        // PHUONG AN DU PHONG NEU KHONG CO CURL
        // -------------------------------------------------

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $postData,
                'timeout' => 15,
                'ignore_errors' => true
            ]
        ]);

        $response = @file_get_contents(
            $url,
            false,
            $context
        );

        if ($response === false) {
            error_log(
                'HPComputer reCAPTCHA CONNECTION_ERROR'
            );
            return false;
        }
    }

    // -------------------------------------------------
    // DOC PHAN HOI GOOGLE
    // -------------------------------------------------

    $result = json_decode($response, true);

    if (!is_array($result)) {
        error_log(
            'HPComputer reCAPTCHA INVALID_JSON: ' . json_last_error_msg()
        );
        return false;
    }

    // -------------------------------------------------
    // KIEM TRA KET QUA
    // -------------------------------------------------

    if (($result['success'] ?? false) !== true) {

        $errors = $result['error-codes'] ?? [];

        error_log(
            'HPComputer reCAPTCHA GOOGLE_ERROR: ' .
            implode(', ', $errors)
        );

        return false;
    }

    // Ghi lai hostname Google xac nhan
    error_log(
        'HPComputer reCAPTCHA SUCCESS - HOSTNAME: ' .
        ($result['hostname'] ?? 'UNKNOWN')
    );

    return true;
}
