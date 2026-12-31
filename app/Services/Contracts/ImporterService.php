<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Concerns\ImportsViaPreview;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ImporterService
{
    use ImportsViaPreview;

    /**
     * Column headers that must be present in the uploaded CSV.
     *
     * @var array<int, string>
     */
    protected const REQUIRED_COLUMNS = [
        'contractable_type',
        'contractable_id',
        'title',
        'owner_id',
        'start_date',
    ];

    /**
     * Column headers that are read when present.
     *
     * @var array<int, string>
     */
    protected const OPTIONAL_COLUMNS = [
        'description',
        'end_date',
        'renewal_date',
        'notice_period_days',
        'auto_renews',
        'renewal_term_months',
        'value',
        'currency',
        'billing_frequency',
        'signed_at',
    ];

    /**
     * Inject the required services into the importer service.
     */
    public function __construct(
        protected readonly DataPreparationService $dataPreparation,
        protected readonly ContractableTypeRegistryService $registry,
        protected readonly AuditLogService $auditLogService,
    ) {}

    /**
     * The private-disk directory this module's uploads are stored under.
     */
    protected function importStoragePath(): string
    {
        return 'imports/contracts';
    }

    /**
     * The Log::ACTION_IMPORT_* constant for this module's batch log entry.
     */
    protected function importAuditAction(): int
    {
        return Log::ACTION_IMPORT_CONTRACT;
    }

    /**
     * Persist a single validated row as a new Contract.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     */
    protected function persistRow(
        array $data,
        int $actorId,
        array $context = []
    ): void {
        $this->createContract(
            $this->attributesFromRow($data),
            $actorId,
        );
    }

    /**
     * Import contracts from an uploaded CSV file.
     *
     * @return array{
     *     imported: int,
     *     skipped: array<int, array{row: int, reason: string}>
     * }
     */
    public function import(
        UploadedFile $file,
        int $actorId
    ): array {
        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return [
                'imported' => 0,
                'skipped' => [[
                    'row' => 0,
                    'reason' => 'The file could not be read.',
                ]],
            ];
        }

        $header = $this->readHeader($handle);

        $missing = array_diff(self::REQUIRED_COLUMNS, $header);

        if ($missing !== []) {
            fclose($handle);

            return [
                'imported' => 0,
                'skipped' => [[
                    'row' => 0,
                    'reason' => 'Missing required column(s): '
                        .implode(', ', $missing),
                ]],
            ];
        }

        $imported = 0;
        $skipped = [];
        $rowNumber = 1;
        $actor = User::findOrFail($actorId);

        try {
            DB::transaction(function () use (
                $handle,
                $header,
                $actor,
                $actorId,
                &$imported,
                &$skipped,
                &$rowNumber,
            ): void {
                while (($row = fgetcsv($handle, escape: '')) !== false) {
                    $rowNumber++;

                    if (count($row) !== count($header)) {
                        $skipped[] = [
                            'row' => $rowNumber,
                            'reason' => sprintf(
                                'Expected %d columns but found %d',
                                count($header),
                                count($row),
                            ),
                        ];

                        continue;
                    }

                    $data = array_combine($header, $row);

                    $error = $this->validateRow($data);

                    if ($error !== null) {
                        $skipped[] = [
                            'row' => $rowNumber,
                            'reason' => $error,
                        ];

                        continue;
                    }

                    $contract = $this->createContract(
                        $this->attributesFromRow($data),
                        $actorId,
                    );

                    $this->auditLogService->record(
                        Log::ACTION_IMPORT_CONTRACT,
                        $actor,
                        $contract,
                        [
                            'after' => $this->auditLogService->snapshot(
                                $contract,
                            ),
                        ],
                    );

                    $imported++;
                }
            });
        } finally {
            fclose($handle);
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
        ];
    }

    /**
     * Create a contract using prepared attributes.
     *
     * @param  array<string, mixed>  $data
     */
    private function createContract(
        array $data,
        int $actorId
    ): Contract {
        $contract = new Contract;

        $contract->forceFill([
            ...$this->dataPreparation->prepareForCreation($data),
            'created_by' => $actorId,
        ])->save();

        return $contract;
    }

    /**
     * Validate a single row, returning an error string or null if valid.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRow(array $data): ?string
    {
        foreach (self::REQUIRED_COLUMNS as $column) {
            if (empty($data[$column])) {
                return "Missing value for '{$column}'";
            }
        }

        $modelClass = $this->registry->modelClassForKey(
            (string) $data['contractable_type'],
        );

        if (
            $modelClass === null
            || ! $modelClass::query()
                ->whereKey($data['contractable_id'])
                ->exists()
        ) {
            return 'The selected company or supplier does not exist.';
        }

        if (
            ! User::query()
                ->whereKey($data['owner_id'])
                ->exists()
        ) {
            return "'owner_id' {$data['owner_id']} does not exist";
        }

        $startDate = strtotime((string) $data['start_date']);
        $endDate = trim((string) ($data['end_date'] ?? ''));

        if ($startDate === false) {
            return "'start_date' must be a valid date.";
        }

        if ($endDate !== '') {
            $endTimestamp = strtotime($endDate);

            if ($endTimestamp === false) {
                return "'end_date' must be a valid date.";
            }

            if ($endTimestamp < $startDate) {
                return "'end_date' cannot be earlier than 'start_date'.";
            }
        }

        return null;
    }

    /**
     * Read and normalise the CSV header row, skipping any UTF-8 BOM.
     *
     * @param  resource  $handle
     * @return array<int, string>
     */
    private function readHeader($handle): array
    {
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle, escape: '');

        return array_map(
            fn (?string $column): string => strtolower(
                trim((string) $column),
            ),
            $header ?: [],
        );
    }

    /**
     * Trim the allowed columns and convert empty strings to null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributesFromRow(array $data): array
    {
        $attributes = [];

        foreach (
            [...self::REQUIRED_COLUMNS, ...self::OPTIONAL_COLUMNS] as $column
        ) {
            $value = trim((string) ($data[$column] ?? ''));

            // Undo the exporter's formula guard so values round trip.
            if (preg_match("/^'[=+\\-@]/", $value) === 1) {
                $value = substr($value, 1);
            }

            $attributes[$column] = $value === '' ? null : $value;
        }

        // Left blank means "use the default".
        foreach (['auto_renews', 'notice_period_days'] as $column) {
            if ($attributes[$column] === null) {
                unset($attributes[$column]);
            }
        }

        if ($attributes['currency'] !== null) {
            $attributes['currency'] = strtoupper(
                $attributes['currency'],
            );
        }

        return $attributes;
    }
}
