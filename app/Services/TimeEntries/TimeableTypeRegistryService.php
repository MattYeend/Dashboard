<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TimeableTypeRegistryService
{
    /**
     * Allow-list of work item keys a client may send, mapped to their models.
     *
     * @var array<string, class-string<Model>>
     */
    public const TYPES = [
        'task' => Task::class,
        'project' => Project::class,
        'ticket' => Ticket::class,
    ];

    /**
     * The keys a client may send.
     *
     * @return array<int, string>
     */
    public function keys(): array
    {
        return self::keysList();
    }

    /**
     * The keys a client may send, for use where the service is not injected
     * (form request rules and messages).
     *
     * @return array<int, string>
     */
    public static function keysList(): array
    {
        return array_keys(self::TYPES);
    }

    /**
     * Select options for the frontend.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function options(): array
    {
        return array_map(
            fn (string $key): array => ['key' => $key, 'label' => ucfirst($key)],
            $this->keys()
        );
    }

    /**
     * The model class for a key, or null when the key is not allowed.
     *
     * @return class-string<Model>|null
     */
    public function classFor(string $key): ?string
    {
        return self::TYPES[$key] ?? null;
    }

    /**
     * The value stored in timeable_type for a key, or null when not allowed.
     */
    public function morphClassFor(string $key): ?string
    {
        $class = $this->classFor($key);

        return $class === null ? null : (new $class())->getMorphClass();
    }

    /**
     * The key for a stored timeable_type, or null when it is not recognised.
     */
    public function keyFor(?string $storedType): ?string
    {
        if ($storedType === null) {
            return null;
        }

        foreach (self::TYPES as $key => $class) {
            if ($storedType === $class || $storedType === (new $class())->getMorphClass()) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Find the work item in the current organisation that the actor may view.
     *
     * @throws ValidationException
     */
    public function resolveVisible(string $key, int $id, User $actor): Model
    {
        $timeable = $this->find($key, $id);

        if ($timeable === null || ! $actor->can('view', $timeable)) {
            throw ValidationException::withMessages([
                'timeable_id' => 'The selected work item does not exist or you cannot log time against it.',
            ]);
        }

        return $timeable;
    }

    /**
     * Whether the actor can log time against the work item.
     */
    public function canUse(string $key, int $id, User $actor): bool
    {
        $timeable = $this->find($key, $id);

        return $timeable !== null && $actor->can('view', $timeable);
    }

    /**
     * Tenant scoped lookup through the model's global scope.
     */
    private function find(string $key, int $id): ?Model
    {
        $class = $this->classFor($key);

        if ($class === null || $id < 1) {
            return null;
        }

        return $class::query()->find($id);
    }
}