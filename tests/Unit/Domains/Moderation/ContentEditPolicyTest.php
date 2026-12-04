<?php

declare(strict_types=1);

use App\Domains\Moderation\Support\ContentEdit;
use App\Domains\Moderation\Support\ContentEditPolicy;

mutates(ContentEditPolicy::class, ContentEdit::class);

it('keeps content public when only the fields a domain names changed', function (): void {
    $policy = new ContentEditPolicy(['price', 'currency']);

    expect($policy->needsReview(new ContentEdit(['price'])))->toBeFalse()
        ->and($policy->needsReview(new ContentEdit(['price', 'currency'])))->toBeFalse()
        ->and($policy->needsReview(new ContentEdit(['currency', 'price'])))->toBeFalse();
});

it('sends any other field back to review, alone or beside a field that stays public', function (): void {
    $policy = new ContentEditPolicy(['price', 'currency']);

    expect($policy->needsReview(new ContentEdit(['title'])))->toBeTrue()
        ->and($policy->needsReview(new ContentEdit(['price', 'title'])))->toBeTrue()
        ->and($policy->needsReview(new ContentEdit(['title', 'price'])))->toBeTrue();
});

it('sends a new file back to review, and keeps public a file removed or moved', function (): void {
    $policy = new ContentEditPolicy(['price']);

    expect($policy->needsReview(new ContentEdit([], filesChanged: true, filesAdded: true)))->toBeTrue()
        ->and($policy->needsReview(new ContentEdit(['price'], filesChanged: true, filesAdded: true)))->toBeTrue()
        ->and($policy->needsReview(new ContentEdit([], filesChanged: true)))->toBeFalse()
        ->and($policy->needsReview(new ContentEdit(['price'], filesChanged: true)))->toBeFalse();
});

it('reviews every field when a domain names none', function (): void {
    $policy = new ContentEditPolicy([]);

    expect($policy->needsReview(new ContentEdit(['price'])))->toBeTrue()
        ->and($policy->needsReview(new ContentEdit([])))->toBeFalse();
});

it('knows an edit that changed nothing', function (): void {
    expect(new ContentEdit([])->isEmpty())->toBeTrue()
        ->and(new ContentEdit(['price'])->isEmpty())->toBeFalse()
        ->and(new ContentEdit([], filesChanged: true)->isEmpty())->toBeFalse()
        ->and(new ContentEdit([], filesChanged: false, filesAdded: false)->isEmpty())->toBeTrue();
});

it('counts added files as changed files', function (): void {
    $edit = new ContentEdit([], filesChanged: false, filesAdded: true);

    expect($edit->filesChanged)->toBeTrue()
        ->and($edit->isEmpty())->toBeFalse();
});
