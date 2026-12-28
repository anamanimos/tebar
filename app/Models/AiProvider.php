<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class AiProvider extends Model
{
    public const DRIVERS = ['openai', 'cloudflare', 'gemini', 'anthropic'];

    protected $fillable = [
        'user_id',
        'name',
        'preset_key',
        'driver',
        'base_url',
        'account_id',
        'api_key',
        'text_model',
        'image_model',
        'supports_text',
        'supports_image',
        'temperature',
        'max_tokens',
        'timeout_seconds',
        'extra_headers',
        'priority',
        'is_active',
        'is_default',
        'notes',
        'last_tested_at',
        'last_test_ok',
        'last_test_message',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'supports_text' => 'boolean',
            'supports_image' => 'boolean',
            'temperature' => 'float',
            'max_tokens' => 'integer',
            'timeout_seconds' => 'integer',
            'extra_headers' => 'array',
            'priority' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'last_tested_at' => 'datetime',
            'last_test_ok' => 'boolean',
        ];
    }

    public static function tableReady(): bool
    {
        return Schema::hasTable('ai_providers');
    }

    /**
     * Scope providers belonging to the given user (plus shared global rows when userId is null).
     */
    public function scopeForOwner(Builder $query, ?int $userId): Builder
    {
        if ($userId !== null && $userId > 0) {
            return $query->where('user_id', $userId);
        }

        return $query->where(function (Builder $q): void {
            $q->whereNull('user_id')->orWhere('user_id', 0);
        });
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'openai' => [
                'label' => 'OpenAI Official',
                'driver' => 'openai',
                'base_url' => 'https://api.openai.com/v1',
                'text_model' => 'gpt-4o-mini',
                'image_model' => 'gpt-image-1',
                'supports_text' => true,
                'supports_image' => true,
                'temperature' => 0.4,
                'timeout_seconds' => 45,
                'notes' => 'Endpoint resmi OpenAI (Chat Completions & Image Edits).',
            ],
            'raprouter' => [
                'label' => 'RapRouter',
                'driver' => 'openai',
                'base_url' => 'https://llm.rapforum.online/v1',
                'text_model' => 'rap/deepseek-v4.1-flash',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'timeout_seconds' => 45,
                'notes' => 'Gateway RapRouter dengan namespace rap/...',
            ],
            'openrouter' => [
                'label' => 'OpenRouter',
                'driver' => 'openai',
                'base_url' => 'https://openrouter.ai/api/v1',
                'text_model' => 'google/gemini-2.0-flash-001',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'timeout_seconds' => 45,
                'notes' => 'Akses ratusan model via OpenRouter API.',
            ],
            'groq' => [
                'label' => 'Groq Cloud',
                'driver' => 'openai',
                'base_url' => 'https://api.groq.com/openai/v1',
                'text_model' => 'llama-3.3-70b-versatile',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'timeout_seconds' => 30,
                'notes' => 'Inference sangat cepat (Llama / Mixtral / Qwen).',
            ],
            'deepseek' => [
                'label' => 'DeepSeek API',
                'driver' => 'openai',
                'base_url' => 'https://api.deepseek.com/v1',
                'text_model' => 'deepseek-chat',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'timeout_seconds' => 45,
                'notes' => 'Endpoint resmi DeepSeek.',
            ],
            'gemini' => [
                'label' => 'Google Gemini',
                'driver' => 'gemini',
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
                'text_model' => 'gemini-2.5-flash',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'timeout_seconds' => 45,
                'notes' => 'Google Gemini REST API v1beta.',
            ],
            'anthropic' => [
                'label' => 'Anthropic Claude',
                'driver' => 'anthropic',
                'base_url' => 'https://api.anthropic.com/v1',
                'text_model' => 'claude-3-5-haiku-latest',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'max_tokens' => 1024,
                'timeout_seconds' => 45,
                'notes' => 'Anthropic Messages API.',
            ],
            'cloudflare' => [
                'label' => 'Cloudflare Workers AI',
                'driver' => 'cloudflare',
                'base_url' => '',
                'text_model' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
                'image_model' => '@cf/black-forest-labs/flux-2-klein-9b',
                'supports_text' => true,
                'supports_image' => true,
                'temperature' => 0.4,
                'timeout_seconds' => 60,
                'notes' => 'Memerlukan Cloudflare Account ID & Workers AI API Token.',
            ],
            'ollama' => [
                'label' => 'Ollama / Local LLM',
                'driver' => 'openai',
                'base_url' => 'http://127.0.0.1:11434/v1',
                'text_model' => 'llama3.2',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'timeout_seconds' => 90,
                'notes' => 'LLM lokal (API Key opsional).',
            ],
            'custom' => [
                'label' => 'Custom Provider',
                'driver' => 'openai',
                'base_url' => '',
                'text_model' => '',
                'image_model' => '',
                'supports_text' => true,
                'supports_image' => false,
                'temperature' => 0.4,
                'timeout_seconds' => 45,
                'notes' => 'Spesifikasi bebas sesuai provider Anda.',
            ],
        ];
    }
}
