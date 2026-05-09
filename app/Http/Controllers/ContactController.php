<?php

namespace App\Http\Controllers;

use App\Services\ContactDiscoveryService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ContactController extends Controller
{
    public function __construct(private ContactDiscoveryService $contactDiscoveryService)
    {
    }

    public function getContactDetails(Request $request): JsonResponse
    {
        ini_set('max_execution_time', '300');
        $request->validate([
            'url' => 'required|url',
        ]);

        $url = $request->input('url');
        $mcpUrl = 'https://jiri-spilka--playwright-mcp-server.apify.actor/mcp';
        $apiKey = env('OPENAI_API_KEY');

        if (!$apiKey) {
            return response()->json(['error' => 'OpenAI API key not configured'], 500);
        }

        try {
            $result = $this->contactDiscoveryService->fetchContactDetails($url, $mcpUrl, $apiKey);
            if (!is_array($result) || empty($result)) {
                return response()->json($this->contactDetailsFallback($url, 'Empty service response'));
            }
            if ($this->shouldUseFallbackForError($result)) {
                return response()->json($this->contactDetailsFallback($url, 'Upstream authentication failed'));
            }

            return response()->json($result);
        } catch (Throwable $e) {
            return response()->json($this->contactDetailsFallback($url, $e->getMessage()));
        }
    }

    public function searchCompanyUrl(Request $request): JsonResponse
    {
        ini_set('max_execution_time', '120');
        $request->validate([
            'company_name' => 'required|string|max:255',
            'company_address' => 'nullable|string|max:500',
            'head_office_address' => 'nullable|string|max:500',
            'head_office_prefecture' => 'nullable|string|max:255',
        ]);

        $companyName = $request->input('company_name');
        $companyAddress = $request->input('company_address');
        $headOfficeAddress = $request->input('head_office_address');
        $headOfficePrefecture = $request->input('head_office_prefecture');
        $apiKey = env('OPENAI_API_KEY');

        if (!$apiKey) {
            return response()->json(['error' => 'OpenAI API key not configured'], 500);
        }

        try {
            $result = $this->contactDiscoveryService->fetchCompanyUrl(
                $companyName,
                $companyAddress,
                $headOfficeAddress,
                $headOfficePrefecture,
                $apiKey
            );
            if (!is_array($result) || empty($result)) {
                return response()->json($this->companyUrlFallback($companyName, 'Empty service response'));
            }
            if ($this->shouldUseFallbackForError($result)) {
                return response()->json($this->companyUrlFallback($companyName, 'Upstream authentication failed'));
            }

            return response()->json($result);
        } catch (Throwable $e) {
            return response()->json($this->companyUrlFallback($companyName, $e->getMessage()));
        }
    }

    public function summarizeMemos(Request $request): JsonResponse
    {
        ini_set('max_execution_time', '120');
        $validated = $request->validate([
            'memos' => 'required|array|min:1',
            'memos.*' => 'required|string',
        ]);

        $apiKey = env('OPENAI_API_KEY');
        if (!$apiKey) {
            return response()->json(['error' => 'OpenAI API key not configured'], 500);
        }

        try {
            $result = $this->contactDiscoveryService->summarizeMemos($validated['memos'], $apiKey);
            if (!is_array($result) || empty($result)) {
                return response()->json($this->memoSummaryFallback('Empty service response'));
            }
            if ($this->shouldUseFallbackForError($result)) {
                return response()->json($this->memoSummaryFallback('Upstream authentication failed'));
            }

            return response()->json($result);
        } catch (Throwable $e) {
            return response()->json($this->memoSummaryFallback($e->getMessage()));
        }
    }

    public function streamChat(Request $request): StreamedResponse|JsonResponse
    {
        $validated = $request->validate([
            'messages' => 'required|array|min:1',
            'messages.*.role' => 'required|string',
            'messages.*.content' => 'required',
            'model' => 'nullable|string',
            'max_tokens' => 'nullable|integer|min:1|max:4096',
            'temperature' => 'nullable|numeric|min:0|max:2',
        ]);

        $apiKey = env('OPENAI_API_KEY');
        if (!$apiKey) {
            return response()->json(['error' => 'OpenAI API key not configured'], 500);
        }

        $openaiPayload = json_encode([
            'model' => $validated['model'] ?? 'gpt-4o',
            'messages' => $validated['messages'],
            'stream' => true,
            'max_tokens' => $validated['max_tokens'] ?? 1024,
            'temperature' => $validated['temperature'] ?? 0.7,
        ]);

        if ($openaiPayload === false) {
            return response()->json(['error' => 'Could not encode payload'], 500);
        }

        return response()->stream(function () use ($apiKey, $openaiPayload): void {
            set_time_limit(0);
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            ob_implicit_flush(true);

            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $openaiPayload,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $apiKey,
                ],
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_WRITEFUNCTION => static function ($ch, $data) {
                    $lines = explode("\n", $data);
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if ($line === '') {
                            continue;
                        }

                        echo $line . "\n\n";
                        flush();

                        if ($line === 'data: [DONE]') {
                            return 0;
                        }
                    }

                    return strlen($data);
                },
            ]);

            curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErrNo = curl_errno($ch);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError && $curlErrNo !== 23) {
                echo 'data: ' . json_encode(['error' => $curlError]) . "\n\n";
                flush();
            }

            if ($httpCode && $httpCode >= 400) {
                echo 'data: ' . json_encode(['error' => "OpenAI returned HTTP {$httpCode}"]) . "\n\n";
                flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function contactDetailsFallback(string $url, string $reason): array
    {
        return [
            'url' => $url,
            'contact_numbers' => [],
            'emails' => [],
            'contact_persons' => [],
            'warning' => 'Fallback response returned',
            'error' => $reason,
        ];
    }

    private function companyUrlFallback(string $companyName, string $reason): array
    {
        return [
            'company_name' => $companyName,
            'url' => null,
            'confidence' => 'low',
            'note' => 'Fallback response returned',
            'error' => $reason,
        ];
    }

    private function memoSummaryFallback(string $reason): array
    {
        return [
            'summary' => 'Could not generate summary. Fallback response returned.',
            'best_follow_up' => [
                'date' => null,
                'time' => null,
                'reason' => null,
            ],
            'next_meeting' => [
                'date' => null,
                'time' => null,
                'agenda' => null,
            ],
            'todos' => [],
            'risk_flags' => [],
            'error' => $reason,
        ];
    }

    private function shouldUseFallbackForError(array $result): bool
    {
        if (!isset($result['error']) || !is_string($result['error'])) {
            return false;
        }

        $error = strtolower($result['error']);
        return str_contains($error, 'incorrect api key')
            || str_contains($error, 'invalid api key')
            || str_contains($error, 'authentication');
    }
}