<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The form of every refusal in the panel: a reason from a list, and free text (required when the
 * reason is "other"). The owner reads both, the listed reason in their own language.
 */
final class ReasonForm
{
    public const string OTHER = 'other';

    private const int MAX_DETAILS = 1000;

    /**
     * @param  array<string, string>  $reasons
     * @return array{Select, Textarea}
     */
    public static function fields(array $reasons): array
    {
        return [
            Select::make('reason')
                ->label(__('admin.review.reason'))
                ->options($reasons)
                ->required()
                ->live(),
            Textarea::make('details')
                ->label(__('admin.review.details'))
                ->required(fn (Get $get): bool => $get('reason') === self::OTHER)
                ->maxLength(self::MAX_DETAILS)
                ->rows(3),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array{string|null, string|null} The listed reason and the free text.
     */
    public static function read(array $data): array
    {
        return [
            is_string($data['reason'] ?? null) ? $data['reason'] : null,
            is_string($data['details'] ?? null) ? $data['details'] : null,
        ];
    }
}
