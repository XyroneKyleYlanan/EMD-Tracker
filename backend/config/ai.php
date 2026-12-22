<?php

/*
 * The AI service behind the assistant. The first one in AI_PROVIDER answers;
 * the next one takes over when it's busy or used up. To move to another
 * service, set AI_PROVIDER (for example "openai") and its key.
 */
return [
    'default' => 'gemini',

    'assistant' => array_map('trim', explode(',', env('AI_PROVIDER') ?: 'gemini,gemini-backup')),

    // Questions one person can ask in a day. The free plan's own limit is shared by everyone.
    'daily_questions' => (int) (env('AI_DAILY_QUESTIONS') ?: 30),

    'providers' => [
        // Answers in about 2 seconds, much faster than the newer one. Google ends it
        // on this date, and from then on only the next one is asked.
        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'models' => ['text' => ['default' => env('AI_MODEL') ?: 'gemini-3.1-flash-lite']],
            'ends' => env('AI_MODEL') ? null : '2027-05-07',
        ],
        // The same key, but each model has its own free limit.
        'gemini-backup' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'models' => ['text' => ['default' => env('AI_BACKUP_MODEL') ?: 'gemini-3.5-flash-lite']],
        ],
        'openai' => ['driver' => 'openai', 'key' => env('OPENAI_API_KEY')],
    ],
];
