<?php
// =====================================================
// HP COMPUTER
// FILE: includes/recaptcha.php
// CHUC NANG: XAC MINH GOOGLE reCAPTCHA v2
// KHONG SU DUNG PHP CURL
// =====================================================

if (!function_exists('verify_recaptcha')) {

    function verify_recaptcha(string $token): bool
    {
        $configFile = __DIR__ . '/../config/recaptcha.php';

        if (!file_exists($configFile)) {
            error_log('reCAPTCHA: Khong tim thay config/recaptcha.php');
            return false;
        }

        $config = require $configFile;

        $secretKey = trim($config['secret_key'] ?? '');
        $verifyUrl = $config['verify_url']
            ?? 'https://www.google.com/recaptcha/api/siteverify';

        $allowedHostnames = $config['allowed_hostnames'] ?? [];

        if ($secretKey === '' ||
            $secretKey === 'DAN_SECRET_KEY_VAO_DAY') {
            error_log('reCAPTCHA: Chua cau hinh Secret Key.');
            return false;
        }

        if ($token === '') {
            error_log('reCAPTCHA: Token rong.');
            return false;
        }

        // PHP cần allow_url_fopen và OpenSSL để gọi HTTPS.
        if (!ini_get('allow_url_fopen') ||
            !extension_loaded('openssl')) {
            error_log(
                'reCAPTCHA: Can bat allow_url_fopen va OpenSSL.'
            );
            return false;
        }

        // Tạo dữ liệu POST gửi Google.
        $postData = http_build_query([
            'secret'   => $secretKey,
            'response' => $token,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);

        $context = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        =>
                    "Content-Type: application/x-www-form-urlencoded\r\n",
                'content'       => $postData,
                'timeout'       => 10,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        // Gửi yêu cầu xác minh HTTPS tới Google.
        $response = @file_get_contents(
            $verifyUrl,
            false,
            $context
        );

        if ($response === false) {
            $error = error_get_last();

            error_log(
                'reCAPTCHA: Khong ket noi duoc Google. ' .
                ($error['message'] ?? 'Unknown error')
            );

            return false;
        }

        $result = json_decode($response, true);

        if (!is_array($result)) {
            error_log('reCAPTCHA: Google tra ve JSON khong hop le.');
            return false;
        }

        // Google phải xác nhận thành công.
        if (($result['success'] ?? false) !== true) {
            $codes = $result['error-codes'] ?? [];

            error_log(
                'reCAPTCHA: Xac minh that bai. Ma loi: ' .
                implode(', ', $codes)
            );

            return false;
        }

        // Kiểm tra hostname trả về từ Google.
        $hostname = strtolower(
            trim($result['hostname'] ?? '')
        );

        $allowedHostnames = array_map(
            static function ($host) {
                return strtolower(trim($host));
            },
            $allowedHostnames
        );

        if (
            $hostname === '' ||
            !in_array($hostname, $allowedHostnames, true)
        ) {
            error_log(
                'reCAPTCHA: Hostname khong hop le: ' . $hostname
            );

            return false;
        }

        return true;
    }
}
