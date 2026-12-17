<?php

use App\Models\Page;
use App\Models\User;
use App\Rules\UniquePageName;
use Illuminate\Support\Facades\Validator;

/**
 * Page names are lowercased and hyphenated on the way in, so uniqueness has to
 * be judged on the stored form rather than on whatever was typed.
 */

function validateUniqueName(string $name, ?Page $ignoring = null): bool
{
    return Validator::make(
        ['name' => $name],
        ['name' => [new UniquePageName($ignoring)]]
    )->passes();
}

test('a name nothing stores is free', function () {
    expect(validateUniqueName('a-free-name'))->toBeTrue();
});

test('an exact duplicate is rejected', function () {
    Page::factory()->create(['name' => 'taken-name']);

    expect(validateUniqueName('taken-name'))->toBeFalse();
});

test('a name that normalises onto an existing page is rejected', function (string $typed) {
    Page::factory()->create(['name' => 'my-page']);

    expect(validateUniqueName($typed))->toBeFalse();
})->with(['My_Page', 'MY-PAGE', 'my_page', 'My-Page']);

test('the message names the stored form when it differs from the input', function () {
    Page::factory()->create(['name' => 'my-page']);

    $validator = Validator::make(['name' => 'My_Page'], ['name' => [new UniquePageName]]);

    expect($validator->errors()->first('name'))->toContain('my-page');
});

test('a page may keep the name it already has', function () {
    $page = Page::factory()->create(['name' => 'my-page']);

    expect(validateUniqueName('my-page', $page))->toBeTrue()
        ->and(validateUniqueName('My_Page', $page))->toBeTrue();
});

test('a page may not take another page name', function () {
    $mine = Page::factory()->create(['name' => 'mine']);
    Page::factory()->create(['name' => 'theirs']);

    expect(validateUniqueName('theirs', $mine))->toBeFalse();
});

test('creating a page whose name collides after normalising is rejected', function () {
    $user = User::factory()->create();
    Page::factory()->create(['name' => 'my-page']);

    $this->actingAs($user)
        ->postJson(route('page.new'), ['name' => 'My_Page'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name');

    expect(Page::where('name', 'my-page')->count())->toBe(1);
});

test('renaming a page stores the normalised name', function () {
    $user = User::factory()->create();
    $page = $user->pages()->create(['name' => 'before', 'default' => false]);

    $this->actingAs($user)
        ->patchJson(route('page.name.update', $page), ['name' => 'After_Rename'])
        ->assertOk();

    expect($page->fresh()->name)->toBe('after-rename');
});

test('renaming the default page normalises the username too', function () {
    $user = User::factory()->create();
    $page = $user->pages()->create(['name' => 'before', 'default' => true]);

    $this->actingAs($user)
        ->patchJson(route('page.name.update', $page), ['name' => 'New_Name'])
        ->assertOk();

    expect($page->fresh()->name)->toBe('new-name')
        ->and($user->fresh()->username)->toBe('new-name');
});

test('a page may be saved under the name it already has', function () {
    $user = User::factory()->create();
    $page = $user->pages()->create(['name' => 'keep-me', 'default' => false]);

    $this->actingAs($user)
        ->patchJson(route('page.name.update', $page), ['name' => 'keep-me'])
        ->assertOk();

    expect($page->fresh()->name)->toBe('keep-me');
});

test('renaming onto another page name is rejected', function () {
    $user = User::factory()->create();
    $page = $user->pages()->create(['name' => 'mine', 'default' => false]);
    Page::factory()->create(['name' => 'theirs']);

    $this->actingAs($user)
        ->patchJson(route('page.name.update', $page), ['name' => 'Theirs'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name');

    expect($page->fresh()->name)->toBe('mine');
});
