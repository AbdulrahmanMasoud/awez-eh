<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Support;

use App\Domains\Moderation\Contracts\ReportableKind;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The kinds of things residents can report, by their short names. Each domain registers its own
 * (ReportKindsServiceProvider); a kind added later (reviews, step 3.2) is one more line there.
 */
final class ReportableKinds
{
    /** @var array<string, ReportableKind> */
    private array $kinds = [];

    public function register(ReportableKind ...$kinds): void
    {
        foreach ($kinds as $kind) {
            $this->kinds[$kind->type()] = $kind;
        }
    }

    public function has(string $type): bool
    {
        return isset($this->kinds[$type]);
    }

    public function of(string $type): ReportableKind
    {
        return $this->kinds[$type] ?? throw new InvalidArgumentException("Nothing of type [{$type}] can be reported.");
    }

    public function for(Model $item): ReportableKind
    {
        return $this->of($item->getMorphClass());
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->kinds);
    }
}
