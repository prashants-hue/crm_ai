<?php

namespace App\Support\Prompts;

class ContactPromptBuilder
{
    public static function contactDetails(string $url): string
    {
        return <<<PROMPT
Use the browser to navigate to: {$url}

1. Use browser_navigate to go to the URL
2. Use browser_wait_for to wait for the page to fully load
3. Use browser_snapshot to capture the page structure (do NOT use browser_take_screenshot)
4. Look at the page content to find:
   - contact phone number(s)
   - contact email address(es)
   - contact person name(s) (owner, manager, sales/contact person, etc.)
   Check the header, footer, contact/about section, team section, and any visible phone/tel/mailto links.
5. Use browser_close to close the browser when done

Recovery: If browser_navigate or browser_wait_for fails, perform this recovery cycle before giving up:
  a. Call browser_close to terminate the current session
  b. Call browser_navigate again to retry loading the URL
  d. If it still fails after one recovery attempt, proceed to the error response below.

If the page does not load or no contact details are found, use browser_close then respond with:
{"error":"<reason why extraction failed>"}

Otherwise use browser_close, then respond ONLY with raw JSON (no markdown code blocks), exactly:
{"url":"{$url}","contact_numbers":["<phone1>","<phone2>"],"emails":["<email1>","<email2>"],"contact_persons":["<person1>","<person2>"]}
PROMPT;
    }

    public static function companyUrl(
        string $companyName,
        ?string $companyAddress,
        ?string $headOfficeAddress,
        ?string $headOfficePrefecture
    ): string {
        $companyAddressText = $companyAddress ?: 'N/A';
        $headOfficeAddressText = $headOfficeAddress ?: 'N/A';
        $headOfficePrefectureText = $headOfficePrefecture ?: 'N/A';

        return <<<PROMPT
Find the official website URL for this company: {$companyName}
Company address: {$companyAddressText}
Head office address: {$headOfficeAddressText}
Head office prefecture: {$headOfficePrefectureText}

Instructions:
1. Use web search results to identify the most likely official company homepage.
2. Use the provided address/prefecture details to disambiguate same-name companies.
3. Prefer the primary company domain over social profiles, listing websites, or news pages.
4. If multiple possible domains exist, choose the best possible official one.
5. Always return one best-guess URL if any credible candidate exists.

Respond ONLY with raw JSON (no markdown), in one of these formats:
{"company_name":"{$companyName}","url":"https://example.com","confidence":"high|medium|low","note":"short reason"}
or, only when absolutely no credible URL exists,
{"error":"<reason why URL was not found confidently>"}
PROMPT;
    }

    public static function companyUrlFallback(
        string $companyName,
        ?string $companyAddress,
        ?string $headOfficeAddress,
        ?string $headOfficePrefecture
    ): string {
        $companyAddressText = $companyAddress ?: 'N/A';
        $headOfficeAddressText = $headOfficeAddress ?: 'N/A';
        $headOfficePrefectureText = $headOfficePrefecture ?: 'N/A';

        return <<<PROMPT
Company name: {$companyName}
Company address: {$companyAddressText}
Head office address: {$headOfficeAddressText}
Head office prefecture: {$headOfficePrefectureText}

Choose the single best possible official website URL candidate, even if ambiguous.
Do not refuse due to ambiguity. Return your best guess with low confidence if needed.
Avoid directories, social profiles, and third-party listings.
Use address/prefecture to select the closest matching company identity.

Respond ONLY with raw JSON (no markdown), exactly:
{"company_name":"{$companyName}","url":"https://example.com","confidence":"high|medium|low","note":"best-guess due to ambiguity"}
PROMPT;
    }

    public static function memoSummary(array $memos): string
    {
        $formattedMemos = '';
        foreach ($memos as $index => $memo) {
            $number = $index + 1;
            $formattedMemos .= "Memo {$number}:\n{$memo}\n\n";
        }

        return <<<PROMPT
You are analyzing CRM call history notes and internal memos.

Input memos:
{$formattedMemos}

Task:
1. Identify key outcomes, pending actions, blockers, and commitments.
2. Recommend the best follow-up date and time based on urgency and timeline clues in the memos.
3. Suggest the next meeting schedule (date, time, and short agenda).
4. Extract actionable todos with owner (if inferable) and priority (high/medium/low).
5. Provide a concise summary suitable for CRM follow-up planning.

Rules:
- Prefer explicit dates/times in memos; if missing, infer a practical schedule.
- Use ISO date format (YYYY-MM-DD) and 24h time format (HH:MM) where possible.
- If something is unknown, return null for that field.
- Respond ONLY in raw JSON (no markdown).

Return exactly this JSON shape:
{
  "summary": "<short business summary>",
  "best_follow_up": {
    "date": "YYYY-MM-DD or null",
    "time": "HH:MM or null",
    "reason": "<why this timing>"
  },
  "next_meeting": {
    "date": "YYYY-MM-DD or null",
    "time": "HH:MM or null",
    "agenda": "<short proposed agenda>"
  },
  "todos": [
    {
      "task": "<todo>",
      "owner": "<name/team or null>",
      "priority": "high|medium|low",
      "due_date": "YYYY-MM-DD or null"
    }
  ],
  "risk_flags": ["<risk1>", "<risk2>"]
}
PROMPT;
    }
}
