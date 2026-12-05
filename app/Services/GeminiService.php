<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    public function generate(
        string $prompt,
        ?string $system = null,
        int $maxTokens = 400
    ): ?string {

        $apiKey = config('services.gemini.key');

        $models = array_unique(array_filter([
            config('services.gemini.model', 'gemini-3.5-flash-lite'),
            config('services.gemini.fallback_model', 'gemini-3.8-flash'),
        ]));

        if (empty($apiKey)) {
            Log::error('Gemini API key is missing.');
            return null;
        }

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $prompt]],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        if ($system) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $system]],
            ];
        }

        foreach ($models as $model) {
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    $response = Http::connectTimeout(15)
                        ->timeout(35)
                        ->withHeaders([
                            'Content-Type' => 'application/json',
                            'x-goog-api-key' => $apiKey,
                        ])
                        ->post(
                            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                            $payload
                        );

                    if ($response->successful()) {
                        $parts = $response->json(
                            'candidates.0.content.parts',
                            []
                        );

                        $text = collect($parts)
                            ->pluck('text')
                            ->filter(fn ($value) =>
                                is_string($value) && trim($value) !== ''
                            )
                            ->implode("\n");

                        if (trim($text) !== '') {
                            Log::info('Gemini response generated', [
                                'model' => $model,
                            ]);

                            return trim($text);
                        }

                        Log::warning('Gemini returned empty output', [
                            'model' => $model,
                            'finish_reason' => $response->json(
                                'candidates.0.finishReason'
                            ),
                        ]);

                        break;
                    }

                    $status = $response->status();

                    Log::warning('Gemini request failed', [
                        'model' => $model,
                        'attempt' => $attempt,
                        'status' => $status,
                        'body' => substr($response->body(), 0, 500),
                    ]);

                    if (in_array($status, [429, 500, 502, 503, 504])) {
                        if ($attempt < 2) {
                            sleep(1);
                            continue;
                        }

                        break;
                    }

                    return null;

                } catch (\Throwable $e) {
                    Log::error('Gemini connection error', [
                        'model' => $model,
                        'attempt' => $attempt,
                        'error' => $e->getMessage(),
                    ]);

                    if ($attempt < 2) {
                        sleep(1);
                        continue;
                    }

                    break;
                }
            }

            Log::warning('Moving to next Gemini model', [
                'failed_model' => $model,
            ]);
        }

        Log::error('All Gemini models failed.');

        return null;
    }

    public function refineLeaveReason(
        string $roughReason,
        string $leaveType
    ): ?string {

        $system = 'You rewrite short leave reasons into clear, professional sentences of one or two sentences. '
            . 'Keep the meaning exact. Do not add new facts. Do not use emojis or em dashes.';

        $prompt = "Leave type: {$leaveType}\n"
            . "Rough reason: {$roughReason}\n"
            . 'Return only the rewritten reason, nothing else.';

        return $this->generate($prompt, $system, 120);
    }

    public function suggestTimesheetEntry(
        string $projectName,
        string $date,
        ?string $hint = null
    ): ?string {

        $system = 'You write concise, professional task descriptions for timesheets. '
            . 'One or two sentences describing typical work on the given project. '
            . 'Do not use emojis or em dashes.';

        $prompt = "Project: {$projectName}\n"
            . "Date: {$date}\n"
            . ($hint ? "Hint: {$hint}\n" : '')
            . 'Return only the task description.';

        return $this->generate($prompt, $system, 120);
    }

    public function autofillTimesheet(
        string $description,
        array $workDays,
        array $projects
    ): ?array {
        $system = 'You are an intelligent timesheet assistant.
        Generate professional timesheet entries based strictly on the supplied work description.
        Only use the supplied dates and projects.
        Do not invent meetings, deliverables or achievements.
        Return valid JSON only, without Markdown.';

        $prompt = json_encode([
            'description' => $description,
            'work_days' => $workDays,
            'projects' => $projects,
            'required_format' => [
                'entries' => [
                    [
                        'date' => 'YYYY-MM-DD',
                        'project_id' => 1,
                        'hours' => 8,
                        'description' => 'Work description',
                    ],
                ],
            ],
        ], JSON_PRETTY_PRINT);

        $response = $this->generate($prompt, $system, 2000);

        if (!$response) {
            return null;
        }

        $response = preg_replace(
            '/^```(?:json)?\s*|\s*```$/i',
            '',
            trim($response)
        );

        $decoded = json_decode($response, true);

        if (!is_array($decoded) || !isset($decoded['entries'])) {
            Log::warning('Invalid Gemini timesheet response.');
            return null;
        }

        $allowedDates = array_flip($workDays);
        $allowedProjects = [];
        foreach ($projects as $project) {
            $allowedProjects[(int) $project['id']] = $project['name'];
        }

        $validatedEntries = [];

        foreach ($decoded['entries'] as $entry) {
            $date = $entry['work_date'] ?? $entry['date'] ?? null;
            $desc = $entry['task_description'] ?? $entry['description'] ?? null;

            if (!isset($date, $entry['project_id'], $desc)) {
                continue;
            }

            $projectId = (int) $entry['project_id'];

            if (
                !isset($allowedDates[$date]) ||
                !isset($allowedProjects[$projectId]) ||
                !is_string($desc) ||
                trim($desc) === ''
            ) {
                continue;
            }

            $hours = isset($entry['hours']) && is_numeric($entry['hours'])
                ? min(8.0, max(0.5, (float) $entry['hours']))
                : 8.0;

            $validatedEntries[] = [
                'work_date' => $date,
                'date' => $date,
                'project_id' => $projectId,
                'project_name' => $allowedProjects[$projectId],
                'task_description' => trim($desc),
                'description' => trim($desc),
                'hours' => $hours,
            ];
        }

        return empty($validatedEntries) ? null : $validatedEntries;
    }

    public function describeAssetIssue(string $assetModel, string $roughIssue): ?string
    {
        $system = 'You rewrite short IT hardware/software issue notes into a clear, concise 1-2 sentence support report. Keep facts exact. No emojis or em dashes.';
        $prompt = "Device: {$assetModel}\nRough issue: {$roughIssue}\nReturn only the polished issue description.";

        return $this->generate($prompt, $system, 140);
    }

    public function summarizeDocument(string $title, string $category, string $text): ?string
    {
        $system = 'You summarize company or HR documents in 2-3 clear sentences. Do not invent details. No emojis or em dashes.';
        $snippet = mb_substr(trim($text), 0, 6000);
        $prompt = "Title: {$title}\nCategory: {$category}\n\nContent:\n{$snippet}\n\nReturn only the summary.";

        return $this->generate($prompt, $system, 220);
    }
}
