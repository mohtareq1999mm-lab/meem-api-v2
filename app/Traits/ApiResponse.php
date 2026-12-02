<?php

namespace App\Traits;

use App\Support\NoticeTranslator;

// Parity port of Marvel\Traits\ApiResponse (legacy packages/marvel/src/Traits/ApiResponse.php lines 7-32).

trait ApiResponse
{
    public function apiResponse($message, $status, $success = true, $data = [])
    {
        if (is_string($message)) {
            $message = $this->translateNotice($message);
        }
        $result = [
            'status' => $status,
            'message' => $message,
            'success' => $success,
        ];
        if (! empty($data)) {
            $result['data'] = $data;
        }

        return response()->json($result, $status);
    }

    private function translateNotice(string $key, array $replace = []): string
    {
        return app(NoticeTranslator::class)->translate($key, $replace);
    }
}
