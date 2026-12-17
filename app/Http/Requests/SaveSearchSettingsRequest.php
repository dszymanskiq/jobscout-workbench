<?php

namespace App\Http\Requests;

use App\Enums\CodingAgent;
use App\Services\CodingAgentModelCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSearchSettingsRequest extends FormRequest
{
    public function rules(CodingAgentModelCatalog $catalog): array
    {
        return [
            'agent' => ['required', Rule::enum(CodingAgent::class)],
            'agent_model' => [
                'bail', 'nullable', 'string', 'max:255',
                function (string $attribute, string $model, Closure $fail) use ($catalog): void {
                    $value = $this->input('agent');
                    $agent = is_string($value) ? CodingAgent::tryFrom($value) : null;
                    if ($agent === null) {
                        return;
                    }

                    $saved = $this->user()->searchSettings()->first();
                    if ($saved?->agent === $agent && $saved->agent_model === $model) {
                        return;
                    }

                    if (! in_array($model, array_column($catalog->state($agent)['models'], 'id'), true)) {
                        $fail('Load the models for this coding agent and choose one from the list.');
                    }
                },
            ],
            'max_results' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
    }
}
