<?php

namespace App\Services;

class OpenAIResponsesService
{
    public function run(string $apiKey, array $payload, int $timeout = 120): array
    {
        $ch = curl_init('https://api.openai.com/v1/responses');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT    => $timeout,
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            return ['error' => 'HTTP request failed: ' . $curlError];
        }

        $data = json_decode($response, true);
        if (isset($data['error'])) {
            return ['error' => $data['error']['message'] ?? 'Unknown API error'];
        }

        $output = '';
        foreach ($data['output'] ?? [] as $item) {
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }

            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text') {
                    $output .= $content['text'] ?? '';
                }
            }
        }

        if (empty(trim($output))) {
            return ['error' => 'Model returned no output', 'status' => $data['status'] ?? null];
        }

        $result = json_decode(trim($output), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            preg_match('/\{[\s\S]*\}/m', $output, $matches);
            $result = json_decode($matches[0] ?? '', true);
        }

        if (empty($result)) {
            return ['error' => 'Could not parse model output as JSON', 'raw' => $output];
        }

        return $result;
    }
}
