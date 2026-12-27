<?php
// Default provider is Groq's free tier — an OpenAI-compatible Chat Completions
// endpoint with no cost at normal staff-assistant volumes. Set
// AMBASA_AI_API_KEY in .env to a Groq API key (console.groq.com/keys) to
// activate it; any other OpenAI-compatible Chat Completions provider works
// too, by overriding AMBASA_AI_ENDPOINT/AMBASA_AI_MODEL.
return [
    'enabled' => filter_var($_ENV['AMBASA_AI_ENABLED'] ?? true, FILTER_VALIDATE_BOOLEAN),
    'api_key' => $_ENV['AMBASA_AI_API_KEY'] ?? $_ENV['OPENAI_API_KEY'] ?? '',
    'endpoint' => $_ENV['AMBASA_AI_ENDPOINT'] ?? 'https://api.groq.com/openai/v1/chat/completions',
    'reasoning_effort' => $_ENV['AMBASA_AI_REASONING_EFFORT'] ?? 'low',
    'model' => $_ENV['AMBASA_AI_MODEL'] ?? 'openai/gpt-oss-120b',
];
