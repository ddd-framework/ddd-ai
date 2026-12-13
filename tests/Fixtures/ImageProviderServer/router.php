<?php

declare(strict_types=1);

/**
 * A stand-in for an image provider's `/v1/images/generations`, run with PHP's built-in server and several workers
 * (`PHP_CLI_SERVER_WORKERS`): each request waits `IMAGE_SERVER_DELAY_SECONDS`, then answers one 1×1 PNG with tokens;
 * a prompt holding `refuse` answers a content-policy refusal (HTTP 400). Each request appends `start end` (seconds
 * with fractions) to the file `IMAGE_SERVER_LOG`, so a test measures how many requests ran at once.
 */
$startedAt = microtime(true);
$requestBody = json_decode((string)file_get_contents('php://input'), true);
usleep((int)(((float)(getenv('IMAGE_SERVER_DELAY_SECONDS') ?: '1')) * 1_000_000));
header('Content-Type: application/json');
if (is_array($requestBody) && str_contains((string)($requestBody['prompt'] ?? ''), 'refuse')) {
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'Your request was rejected by the safety system.', 'code' => 'moderation_blocked']]);
} else {
    echo json_encode([
        'data' => [['b64_json' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==']],
        'quality' => 'medium',
        'usage' => ['input_tokens' => 20, 'output_tokens' => 1000, 'input_tokens_details' => ['text_tokens' => 20, 'image_tokens' => 0], 'output_tokens_details' => ['image_tokens' => 1000]],
    ]);
}
file_put_contents((string)getenv('IMAGE_SERVER_LOG'), sprintf("%.6f %.6f\n", $startedAt, microtime(true)), FILE_APPEND | LOCK_EX);
