<?php

declare(strict_types=1);

// Router for `php -S`: answers like the Gender-API v2 error paths, so the real downloaders can be tested
// without the live API. The path picks the answer.

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

switch ($path) {
    case '/invalid-country':
        http_response_code(400);
        header('Content-Type: application/problem+json');
        echo json_encode([
            'status' => 400,
            'type' => 'https://gender-api.com/en/api-docs/v2/problem-details/invalid-country-code',
            'title' => 'invalid-country-code',
            'detail' => 'The given country code is not valid.',
        ]);
        break;

    case '/limit-exceeded':
        http_response_code(401);
        header('Content-Type: application/problem+json');
        echo json_encode([
            'status' => 401,
            'title' => 'limit-exceeded',
            'detail' => 'Your account has no requests left.',
            'upgrade_url' => 'https://gender-api.com/en/pricing',
        ]);
        break;

    case '/html-error':
        http_response_code(502);
        header('Content-Type: text/html');
        echo '<html><body>Bad Gateway</body></html>';
        break;

    default:
        header('Content-Type: application/json');
        echo json_encode(['result_found' => true, 'gender' => 'male']);
}
