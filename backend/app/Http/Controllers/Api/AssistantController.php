<?php

namespace App\Http\Controllers\Api;

use App\Ai\Assistant;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Ai\Exceptions\AiException;

/**
 * One question to the assistant. The browser keeps the chat and sends it along;
 * nothing of it is saved here.
 */
class AssistantController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'history' => ['sometimes', 'array', 'list', 'max:12'],
            'history.*.from' => ['required', Rule::in(['person', 'assistant'])],
            'history.*.text' => ['required', 'string', 'max:4000'],
        ]);
        if (! config('ai.providers.'.Assistant::services()[0].'.key')) {
            return response()->json(['message' => 'The assistant isn\'t set up yet.'], 503);
        }

        // Several lookups in a row can take longer than PHP's usual 30 seconds.
        if (ini_get('max_execution_time') > 0) {
            set_time_limit(120);
        }

        $assistant = new Assistant($request->user(), $data['history'] ?? []);
        try {
            $answer = $assistant->ask($data['message']);
        } catch (AiException|RequestException $e) {
            report($e);

            return response()->json(['message' => 'The assistant is busy right now. Please try again later.'], 503);
        }

        return response()->json([
            'answer' => $answer ?: ($assistant->card ? 'Check the card below.' : 'I couldn\'t answer that. Try asking it another way.'),
            'card' => $assistant->card,
        ]);
    }
}
