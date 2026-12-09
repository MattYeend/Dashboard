<?php

declare(strict_types=1);

use App\Actions\Categories\SetCategoryVisibility;
use App\Actions\Posts\ApplyPostVisibility;
use App\Models\Category;
use App\Models\Organisation;
use App\Models\Post;
use App\Models\PostTicket;
use App\Models\Ticket;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Multitenancy\Models\Tenant;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

function editorTenantId(): int
{
    $tenant = Tenant::current();

    if ($tenant === null) {
        throw new RuntimeException('No current organisation in this test.');
    }

    return (int) $tenant->id;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function editorPost(array $attributes = []): Post
{
    return Post::factory()->create(array_merge([
        'organisation_id' => editorTenantId(),
    ], $attributes));
}

function editorTicket(string $title = 'Cannot reset my password'): Ticket
{
    return Ticket::factory()->create([
        'organisation_id' => editorTenantId(),
        'title' => $title,
    ]);
}

describe('article suggestions', function () {
    test('returns matching articles with only the safe columns', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket();
        editorPost(['title' => 'Reset your password']);

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q=password")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => ['*' => ['id', 'title', 'slug', 'visibility', 'is_faq']]])
            ->assertJsonMissingPath('data.0.description');
    });

    test('defaults the search to the ticket title', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket('Invoice missing');
        editorPost(['title' => 'Where to find an invoice']);
        editorPost(['title' => 'Unrelated article']);

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Where to find an invoice');
    });

    test('returns at most 10 articles', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket();

        foreach (range(1, 12) as $number) {
            editorPost(['title' => "Billing guide {$number}"]);
        }

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q=Billing")
            ->assertOk()
            ->assertJsonCount(10, 'data');
    });

    test('never includes another organisation\'s articles', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket();
        $other = Organisation::factory()->create();

        $other->execute(fn () => Post::factory()->create([
            'organisation_id' => editorTenantId(),
            'title' => 'Password policy',
        ]));

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q=Password")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });

    test('lists FAQs first', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket();
        editorPost(['title' => 'Password help', 'is_faq' => false]);
        editorPost(['title' => 'Password FAQ', 'is_faq' => true]);

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q=Password")
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Password FAQ');
    });

    test('excludes articles already attached to the ticket', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket();
        $attached = editorPost(['title' => 'Password attached']);
        editorPost(['title' => 'Password available']);

        PostTicket::factory()->between($attached, $ticket)->create();

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q=Password")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Password available');
    });

    test('escapes LIKE wildcards in the search term', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket();
        editorPost(['title' => 'Discount 100%']);
        editorPost(['title' => 'Unrelated article']);

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q=%25")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Discount 100%');
    });

    test('user without link knowledge base permission gets 403', function () {
        $user = $this->userWithNoPermissions();
        $ticket = editorTicket();
        editorPost(['title' => 'Reset your password']);

        $this->actingAs($user)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q=password")
            ->assertForbidden();
    });

    test('unauthenticated user gets 401', function () {
        $ticket = editorTicket();

        $this->getJson("/tickets/{$ticket->id}/article-suggestions")
            ->assertUnauthorized();
    });

    test('search term must be a string', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = editorTicket();

        $this->actingAs($superAdmin)
            ->getJson("/tickets/{$ticket->id}/article-suggestions?q[]=a")
            ->assertJsonValidationErrors(['q']);
    });
});

describe('article editor', function () {
    test('article HTML is purified and the FAQ flag is saved on create', function () {
        $superAdmin = $this->superAdminUser();

        $this->actingAs($superAdmin)
            ->post('/posts', [
                'title' => 'Purified article',
                'description' => '<p>Hello</p><script>alert(1)</script>',
                'is_faq' => true,
            ])
            ->assertSessionHasNoErrors();

        $post = Post::query()->where('title', 'Purified article')->firstOrFail();

        expect($post->description)->toContain('Hello')
            ->and($post->description)->not->toContain('<script')
            ->and($post->is_faq)->toBeTrue()
            ->and($post->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });
});

describe('apply post visibility', function () {
    test('publishes the post when public is requested by a permitted user', function () {
        $superAdmin = $this->superAdminUser();
        $category = Category::factory()->create(['organisation_id' => editorTenantId()]);
        $category->forceFill(['visibility' => Category::VISIBILITY_PUBLIC])->save();
        $post = editorPost(['title' => 'Public article']);
        $post->categories()->attach($category->id);

        app(ApplyPostVisibility::class)($post, $superAdmin, Post::VISIBILITY_PUBLIC);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_PUBLIC)
            ->and($post->fresh()->published_at)->not->toBeNull();
    });

    test('does nothing when the visibility is unchanged, even without permission', function () {
        $user = $this->userWithNoPermissions();
        $post = editorPost();

        $result = app(ApplyPostVisibility::class)($post, $user, Post::VISIBILITY_INTERNAL);

        expect($result->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });

    test('does nothing when no visibility is supplied', function () {
        $user = $this->userWithNoPermissions();
        $post = editorPost();

        $result = app(ApplyPostVisibility::class)($post, $user, null);

        expect($result->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });

    test('a user without permission cannot make a post public', function () {
        $user = $this->userWithNoPermissions();
        $post = editorPost();

        expect(fn () => app(ApplyPostVisibility::class)($post, $user, Post::VISIBILITY_PUBLIC))
            ->toThrow(AuthorizationException::class);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });
});

describe('set category visibility', function () {
    test('a permitted user can make a category public', function () {
        $superAdmin = $this->superAdminUser();
        $category = Category::factory()->create(['organisation_id' => editorTenantId()]);

        app(SetCategoryVisibility::class)($category, $superAdmin, Category::VISIBILITY_PUBLIC);

        expect($category->fresh()->visibility)->toBe(Category::VISIBILITY_PUBLIC);
    });

    test('a user without permission cannot change category visibility', function () {
        $user = $this->userWithNoPermissions();
        $category = Category::factory()->create(['organisation_id' => editorTenantId()]);

        expect(fn () => app(SetCategoryVisibility::class)($category, $user, Category::VISIBILITY_PUBLIC))
            ->toThrow(AuthorizationException::class);

        expect($category->fresh()->visibility)->toBe(Category::VISIBILITY_INTERNAL);
    });

    test('making a category internal hides its articles from the public scope', function () {
        $superAdmin = $this->superAdminUser();
        $category = Category::factory()->create(['organisation_id' => editorTenantId()]);
        $category->forceFill(['visibility' => Category::VISIBILITY_PUBLIC])->save();

        $post = editorPost();
        $post->categories()->attach($category->id);
        $post->forceFill(['visibility' => Post::VISIBILITY_PUBLIC, 'published_at' => now()->subDay()])->save();

        expect(Post::query()->publicVisible()->pluck('id')->all())->toBe([$post->id]);

        app(SetCategoryVisibility::class)($category, $superAdmin, Category::VISIBILITY_INTERNAL);

        expect(Post::query()->publicVisible()->pluck('id')->all())->toBe([]);
    });
});
