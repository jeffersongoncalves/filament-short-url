<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Queue;
use JeffersonGoncalves\Filament\ShortUrl\Resources\CustomDomainResource\Pages\CreateCustomDomain;
use JeffersonGoncalves\Filament\ShortUrl\Resources\CustomDomainResource\Pages\EditCustomDomain;
use JeffersonGoncalves\Filament\ShortUrl\Resources\CustomDomainResource\Pages\ListCustomDomains;
use JeffersonGoncalves\Filament\ShortUrl\Tests\Factories\UserFactory;
use JeffersonGoncalves\LaravelShortUrl\Jobs\VerifyDomainJob;
use JeffersonGoncalves\LaravelShortUrl\Models\CustomDomain;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->admin = UserFactory::new()->create();

    filament()->setCurrentPanel(filament()->getPanel('admin'));

    $this->actingAs($this->admin);
});

it('can render the custom domains list page', function () {
    livewire(ListCustomDomains::class)->assertSuccessful();
});

it('can create a custom domain', function () {
    livewire(CreateCustomDomain::class)
        ->fillForm(['domain' => 'links.example.com'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(CustomDomain::query()->where('domain', 'links.example.com')->exists())->toBeTrue();
});

it('can edit a custom domain', function () {
    $domain = CustomDomain::factory()->create();

    livewire(EditCustomDomain::class, ['record' => $domain->getRouteKey()])
        ->fillForm(['is_wildcard' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($domain->fresh()->is_wildcard)->toBeTrue();
});

it('shows the dns instructions action on the table', function () {
    $domain = CustomDomain::factory()->create();

    livewire(ListCustomDomains::class)->assertActionVisible(TestAction::make('dns_instructions')->table($domain));
});

it('dispatches a VerifyDomainJob for the verify now action', function () {
    Queue::fake();

    $domain = CustomDomain::factory()->create();

    livewire(ListCustomDomains::class)
        ->callTableAction('verify', $domain);

    Queue::assertPushed(VerifyDomainJob::class, fn (VerifyDomainJob $job): bool => $job->customDomainId === $domain->id);
});

it('disables the default toggle until the domain is verified', function () {
    $unverified = CustomDomain::factory()->create();

    livewire(EditCustomDomain::class, ['record' => $unverified->getRouteKey()])
        ->assertFormFieldDisabled('is_default');

    $verified = CustomDomain::factory()->verified()->create();

    livewire(EditCustomDomain::class, ['record' => $verified->getRouteKey()])
        ->assertFormFieldEnabled('is_default');
});

it('ignores an is_default toggle submitted while the domain is unverified', function () {
    $unverified = CustomDomain::factory()->create();

    livewire(EditCustomDomain::class, ['record' => $unverified->getRouteKey()])
        ->fillForm(['is_default' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($unverified->fresh()->is_default)->toBeFalse();
});

it('sets a verified domain as default and clears the previous default', function () {
    $current = CustomDomain::factory()->verified()->create(['is_default' => true]);
    $next = CustomDomain::factory()->verified()->create();

    livewire(EditCustomDomain::class, ['record' => $next->getRouteKey()])
        ->fillForm(['is_default' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($next->fresh()->is_default)->toBeTrue()
        ->and($current->fresh()->is_default)->toBeFalse();
});

it('shows the set default action only for verified, non-default domains', function () {
    $verified = CustomDomain::factory()->verified()->create();
    $default = CustomDomain::factory()->verified()->create(['is_default' => true]);
    $unverified = CustomDomain::factory()->create();

    livewire(ListCustomDomains::class)->assertActionVisible(TestAction::make('set_default')->table($verified))->assertActionHidden(TestAction::make('set_default')->table($default))->assertActionHidden(TestAction::make('set_default')->table($unverified));
});

it('sets a domain as default via the set default table action and clears the previous default', function () {
    $current = CustomDomain::factory()->verified()->create(['is_default' => true]);
    $next = CustomDomain::factory()->verified()->create();

    livewire(ListCustomDomains::class)
        ->callTableAction('set_default', $next);

    expect($next->fresh()->is_default)->toBeTrue()
        ->and($current->fresh()->is_default)->toBeFalse();
});
