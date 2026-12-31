<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Company;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;

class ContractableTypeRegistryService
{
    /**
     * Allow-list of contract parties. Keys are short, UI-facing identifiers.
     * 'model' is the class stored in contracts.contractable_type. A class
     * name is never accepted from the client.
     *
     * @return array<string, array{label: string, model: class-string<Model>, label_field: string}>
     */
    public function all(): array
    {
        return [
            'company' => [
                'label' => 'Company',
                'model' => Company::class,
                'label_field' => 'name',
            ],
            'supplier' => [
                'label' => 'Supplier',
                'model' => Supplier::class,
                'label_field' => 'name',
            ],
        ];
    }

    /**
     * Short keys and labels for the party type select.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function types(): array
    {
        return collect($this->all())
            ->map(fn (array $config, string $key): array => ['value' => $key, 'label' => $config['label']])
            ->values()
            ->all();
    }

    /**
     * Options for the party select. Both models are tenant scoped.
     *
     * @return array<int, array{value: int, label: string}>
     */
    public function optionsFor(string $type): array
    {
        $config = $this->all()[$type] ?? null;

        if ($config === null) {
            return [];
        }

        $field = $config['label_field'];

        return $config['model']::query()
            ->orderBy($field)
            ->get(['id', $field])
            ->map(fn ($item): array => ['value' => (int) $item->getKey(), 'label' => (string) $item->getAttribute($field)])
            ->all();
    }

    /**
     * Resolve a stored class to its short UI key, or an empty string.
     */
    public function keyForModel(?string $modelClass): string
    {
        foreach ($this->all() as $key => $config) {
            if ((new $config['model'])->getMorphClass() === $modelClass) {
                return $key;
            }
        }

        return '';
    }

    /**
     * Resolve the human-readable label for a stored class.
     */
    public function labelForModel(?string $modelClass): ?string
    {
        return $this->all()[$this->keyForModel($modelClass)]['label'] ?? null;
    }

    /**
     * Resolve the class for a short key, or null if it is not allowed.
     *
     * @return class-string<Model>|null
     */
    public function modelClassForKey(string $key): ?string
    {
        return $this->all()[$key]['model'] ?? null;
    }
}
