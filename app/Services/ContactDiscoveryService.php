<?php

namespace App\Services;

use App\Support\Prompts\ContactPromptBuilder;

class ContactDiscoveryService
{
    public function __construct(private OpenAIResponsesService $openAIResponsesService)
    {
    }

    public function fetchContactDetails(string $url, string $mcpUrl, string $apiKey): array
    {
        $payload = [
            'model' => 'gpt-4o',
            'tools' => [
                [
                    'type'             => 'mcp',
                    'server_label'     => 'playwright',
                    'server_url'       => $mcpUrl,
                    'headers'          => [
                        'Authorization' => 'Bearer '.config('services.apify.token'),
                    ],
                    'require_approval' => 'never',
                ]
            ],
            'input' => ContactPromptBuilder::contactDetails($url),
        ];

        $result = $this->openAIResponsesService->run($apiKey, $payload, 300);

        if (isset($result['error']) && str_contains($result['error'], 'not installed')) {
            $result['error'] = 'The MCP server does not have the required browser installed. Please ensure Playwright browsers are installed on the MCP server.';
        }

        return $result;
    }

    public function fetchCompanyUrl(
        string $companyName,
        ?string $companyAddress,
        ?string $headOfficeAddress,
        ?string $headOfficePrefecture,
        string $apiKey
    ): array {
        $payload = [
            'model' => 'gpt-4o',
            'tools' => [
                ['type' => 'web_search_preview'],
            ],
            'input' => ContactPromptBuilder::companyUrl(
                $companyName,
                $companyAddress,
                $headOfficeAddress,
                $headOfficePrefecture
            ),
        ];

        $result = $this->openAIResponsesService->run($apiKey, $payload, 120);

        if (!isset($result['error'])) {
            return $result;
        }

        $fallbackPayload = [
            'model' => 'gpt-4o',
            'tools' => [
                ['type' => 'web_search_preview'],
            ],
            'input' => ContactPromptBuilder::companyUrlFallback(
                $companyName,
                $companyAddress,
                $headOfficeAddress,
                $headOfficePrefecture
            ),
        ];

        $fallbackResult = $this->openAIResponsesService->run($apiKey, $fallbackPayload, 120);

        return isset($fallbackResult['error']) ? $result : $fallbackResult;
    }

    public function summarizeMemos(array $memos, string $apiKey): array
    {
        $payload = [
            'model' => 'gpt-4o',
            'input' => ContactPromptBuilder::memoSummary($memos),
        ];

        return $this->openAIResponsesService->run($apiKey, $payload, 90);
    }
}
