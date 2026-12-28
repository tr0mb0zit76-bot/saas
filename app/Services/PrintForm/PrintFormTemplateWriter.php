<?php

namespace App\Services\PrintForm;

use App\Models\PrintFormTemplate;
use App\Services\DocxPlaceholderExtractor;
use App\Support\PrintFormTemplateTransportScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class PrintFormTemplateWriter
{
    public function __construct(
        private readonly DocxPlaceholderExtractor $placeholderExtractor,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $settings
     */
    public function create(array $validated, array $settings, mixed $sourceFile, ?int $userId): PrintFormTemplate
    {
        $template = PrintFormTemplate::query()->create([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'entity_type' => $validated['entity_type'],
            'document_type' => $validated['document_type'],
            'document_group' => $validated['document_group'],
            'party' => $validated['party'],
            'source_type' => $validated['source_type'],
            'contractor_id' => $validated['contractor_id'] ?? null,
            'own_company_id' => $validated['own_company_id'] ?? null,
            'transport_scope' => $validated['transport_scope'] ?? PrintFormTemplateTransportScope::ANY,
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'requires_internal_signature' => (bool) ($validated['requires_internal_signature'] ?? true),
            'requires_counterparty_signature' => (bool) ($validated['requires_counterparty_signature'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'version' => 1,
            'vue_component' => $validated['source_type'] === 'system' ? 'SystemPrintFormTemplate' : 'ExternalDocxTemplate',
            'pdf_view' => null,
            'settings' => $settings,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        $this->persistSourceFile($template, $sourceFile);

        return $template->refresh();
    }

    public function persistSourceFile(PrintFormTemplate $template, mixed $uploadedFile): void
    {
        if (! $uploadedFile instanceof UploadedFile) {
            return;
        }

        $hadSourceFile = filled($template->file_path) && filled($template->file_disk);

        if ($hadSourceFile) {
            Storage::disk($template->file_disk)->delete($template->file_path);
        }

        $currentVersion = max(1, (int) $template->version);
        $nextVersion = $hadSourceFile ? $currentVersion + 1 : $currentVersion;

        $extension = $uploadedFile->getClientOriginalExtension() ?: 'docx';
        $fileName = Str::slug($template->code).'-v'.$nextVersion.'.'.$extension;
        $path = $uploadedFile->storeAs('print-form-templates/'.$template->id, $fileName, 'local');

        $settings = is_array($template->settings) ? $template->settings : [];
        $settings['pipeline_status'] = 'uploaded';

        $variables = $this->placeholderExtractor->extractFromDisk('local', $path);
        $settings['variables'] = $variables;
        $settings['variable_mapping'] = $this->filterVariableMapping($settings['variable_mapping'] ?? [], $variables);
        $settings['variable_count'] = count($variables);
        $settings['parsed_at'] = now()->toIso8601String();
        $settings['pipeline_status'] = $variables === [] ? 'uploaded_without_placeholders' : 'placeholders_ready';

        $template->forceFill([
            'file_disk' => 'local',
            'file_path' => $path,
            'original_filename' => $uploadedFile->getClientOriginalName(),
            'settings' => $settings,
            'version' => $nextVersion,
        ])->save();
    }

    public function nextContractorTemplateCode(int $contractorId, string $party): string
    {
        $base = 'contractor_'.$contractorId.'_'.$party;
        $code = $base;
        $suffix = 2;

        while (PrintFormTemplate::query()->withoutGlobalScopes()->where('code', $code)->exists()) {
            $code = $base.'_'.$suffix;
            $suffix++;
        }

        return $code;
    }

    /**
     * @param  array<int|string, mixed>  $mapping
     * @param  list<string>  $variables
     * @return array<string, string>
     */
    private function filterVariableMapping(array $mapping, array $variables): array
    {
        $normalized = [];

        foreach ($mapping as $key => $value) {
            if (is_int($key) && is_array($value)) {
                $placeholder = trim((string) ($value['placeholder'] ?? ''));
                $sourcePath = trim((string) ($value['source_path'] ?? ''));
                if ($placeholder !== '' && $sourcePath !== '') {
                    $normalized[$placeholder] = $sourcePath;
                }

                continue;
            }

            if (is_string($key) && is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed !== '') {
                    $normalized[$key] = $trimmed;
                }
            }
        }

        return collect($normalized)
            ->filter(fn (mixed $value, string $key): bool => in_array($key, $variables, true)
                && is_string($value)
                && $value !== ''
                && $value !== $key)
            ->all();
    }
}
