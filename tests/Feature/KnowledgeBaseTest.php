<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Organisation;
use App\Models\Post;
use App\Models\PostTicket;
use App\Models\Ticket;
use Database\Seeders\PostTicketSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\CreatesUsers;

uses(
    LazilyRefreshDatabase::class,
    CreatesUsers::class,
);

function knowledgeBaseCategory(?int $organisationId, string $visibility): Category
{
    $category = Category::factory()->create(['organisation_id' => $organisationId]);
    $category->forceFill(['visibility' => $visibility])->save();

    return $category;
}

/**
 * @param  Category|array<int, Category>  $categories
 * @param  array<string, mixed>  $attributes
 */
function knowledgeBasePost(?int $organisationId, Category|array $categories, array $attributes = []): Post
{
    $post = Post::factory()->create(array_merge([
        'organisation_id' => $organisationId,
    ], $attributes));

    $post->categories()->attach(
        collect(is_array($categories) ? $categories : [$categories])->pluck('id')->all()
    );

    return $post;
}

describe('publish', function () {
    test('user with permission can publish an article', function () {
        $superAdmin = $this->superAdminUser();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($superAdmin->organisation_id, $category, ['title' => 'Reset your password']);

        $this->actingAs($superAdmin)
            ->post("/posts/{$post->id}/publish")
            ->assertRedirect();

        $post->refresh();

        expect($post->visibility)->toBe(Post::VISIBILITY_PUBLIC)
            ->and($post->slug)->toBe('reset-your-password')
            ->and($post->published_at)->not->toBeNull();
    });

    test('user without permission cannot publish an article', function () {
        $user = $this->userWithNoPermissions();
        $category = knowledgeBaseCategory($user->organisation_id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($user->organisation_id, $category);

        $this->actingAs($user)
            ->post("/posts/{$post->id}/publish")
            ->assertStatus(403);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });

    test('unauthenticated user cannot publish an article', function () {
        $organisation = Organisation::factory()->create();
        $category = knowledgeBaseCategory($organisation->id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($organisation->id, $category);

        $this->post("/posts/{$post->id}/publish")
            ->assertRedirect('/login');
    });

    test('publishing into an internal category fails validation', function () {
        $superAdmin = $this->superAdminUser();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_INTERNAL);
        $post = knowledgeBasePost($superAdmin->organisation_id, $category);

        $this->actingAs($superAdmin)
            ->post("/posts/{$post->id}/publish")
            ->assertSessionHasErrors(['categories']);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL)
            ->and($post->fresh()->published_at)->toBeNull();
    });

    test('publishing an article in both a public and an internal category fails validation', function () {
        $superAdmin = $this->superAdminUser();
        $organisationId = $superAdmin->organisation_id;
        $post = knowledgeBasePost($organisationId, [
            knowledgeBaseCategory($organisationId, Category::VISIBILITY_PUBLIC),
            knowledgeBaseCategory($organisationId, Category::VISIBILITY_INTERNAL),
        ]);

        $this->actingAs($superAdmin)
            ->post("/posts/{$post->id}/publish")
            ->assertSessionHasErrors(['categories']);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });

    test('publishing an article with no category fails validation', function () {
        $superAdmin = $this->superAdminUser();
        $post = Post::factory()->create(['organisation_id' => $superAdmin->organisation_id]);

        $this->actingAs($superAdmin)
            ->post("/posts/{$post->id}/publish")
            ->assertSessionHasErrors(['categories']);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });

    test('a user from another organisation cannot publish the article', function () {
        $superAdmin = $this->superAdminUser();
        $other = Organisation::factory()->create();
        $category = knowledgeBaseCategory($other->id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($other->id, $category);

        $response = $this->actingAs($superAdmin)
            ->post("/posts/{$post->id}/publish");

        expect($response->status())->toBeIn([403, 404])
            ->and($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });

    test('slugs stay unique when two titles match', function () {
        $superAdmin = $this->superAdminUser();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_PUBLIC);
        $first = knowledgeBasePost($superAdmin->organisation_id, $category, ['title' => 'Billing FAQ']);
        $second = knowledgeBasePost($superAdmin->organisation_id, $category, ['title' => 'Billing FAQ']);

        $this->actingAs($superAdmin)->post("/posts/{$first->id}/publish");
        $this->actingAs($superAdmin)->post("/posts/{$second->id}/publish");

        expect($first->fresh()->slug)->toBe('billing-faq')
            ->and($second->fresh()->slug)->toBe('billing-faq-1');
    });

    test('publishing does not change an existing slug', function () {
        $superAdmin = $this->superAdminUser();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($superAdmin->organisation_id, $category, ['title' => 'Original title']);

        $this->actingAs($superAdmin)->post("/posts/{$post->id}/publish");
        $post->update(['title' => 'Renamed title']);
        $this->actingAs($superAdmin)->post("/posts/{$post->id}/publish");

        expect($post->fresh()->slug)->toBe('original-title');
    });
});

describe('unpublish', function () {
    test('user with permission can unpublish an article and the slug is kept', function () {
        $superAdmin = $this->superAdminUser();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($superAdmin->organisation_id, $category, ['title' => 'Reset your password']);

        $this->actingAs($superAdmin)->post("/posts/{$post->id}/publish");

        $this->actingAs($superAdmin)
            ->post("/posts/{$post->id}/unpublish")
            ->assertRedirect();

        $post->refresh();

        expect($post->visibility)->toBe(Post::VISIBILITY_INTERNAL)
            ->and($post->published_at)->toBeNull()
            ->and($post->slug)->toBe('reset-your-password');
    });

    test('user without permission cannot unpublish an article', function () {
        $superAdmin = $this->superAdminUser();
        $user = $this->userWithNoPermissions();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($superAdmin->organisation_id, $category);

        $this->actingAs($superAdmin)->post("/posts/{$post->id}/publish");

        $this->actingAs($user)
            ->post("/posts/{$post->id}/unpublish")
            ->assertStatus(403);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_PUBLIC);
    });
});

describe('visibility defaults and scope', function () {
    test('new posts default to internal', function () {
        $superAdmin = $this->superAdminUser();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($superAdmin->organisation_id, $category);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL)
            ->and($post->fresh()->published_at)->toBeNull();
    });

    test('visibility cannot be mass assigned', function () {
        $superAdmin = $this->superAdminUser();
        $category = knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_PUBLIC);
        $post = knowledgeBasePost($superAdmin->organisation_id, $category);

        $post->fill([
            'visibility' => Post::VISIBILITY_PUBLIC,
            'slug' => 'sneaky',
            'published_at' => now(),
        ])->save();

        $post->refresh();

        expect($post->visibility)->toBe(Post::VISIBILITY_INTERNAL)
            ->and($post->slug)->toBeNull()
            ->and($post->published_at)->toBeNull();
    });

    test('publicVisible excludes internal, future dated, uncategorised and internal category posts', function () {
        $superAdmin = $this->superAdminUser();
        $organisationId = $superAdmin->organisation_id;
        $public = knowledgeBaseCategory($organisationId, Category::VISIBILITY_PUBLIC);
        $internal = knowledgeBaseCategory($organisationId, Category::VISIBILITY_INTERNAL);

        $visible = knowledgeBasePost($organisationId, $public);
        $visible->forceFill(['visibility' => 'public', 'published_at' => now()->subDay()])->save();

        $internalPost = knowledgeBasePost($organisationId, $public);

        $future = knowledgeBasePost($organisationId, $public);
        $future->forceFill(['visibility' => 'public', 'published_at' => now()->addDay()])->save();

        $inInternalCategory = knowledgeBasePost($organisationId, $internal);
        $inInternalCategory->forceFill(['visibility' => 'public', 'published_at' => now()->subDay()])->save();

        $inMixedCategories = knowledgeBasePost($organisationId, [$public, $internal]);
        $inMixedCategories->forceFill(['visibility' => 'public', 'published_at' => now()->subDay()])->save();

        $uncategorised = Post::factory()->create(['organisation_id' => $organisationId]);
        $uncategorised->forceFill(['visibility' => 'public', 'published_at' => now()->subDay()])->save();

        $ids = Post::query()->publicVisible()->pluck('id')->all();

        expect($ids)->toBe([$visible->id])
            ->and($ids)->not->toContain($internalPost->id)
            ->and($ids)->not->toContain($future->id)
            ->and($ids)->not->toContain($inInternalCategory->id)
            ->and($ids)->not->toContain($inMixedCategories->id)
            ->and($ids)->not->toContain($uncategorised->id);
    });
});

describe('link article to ticket', function () {
    test('user with permission can link an article to a ticket', function () {
        $superAdmin = $this->superAdminUser();
        $post = knowledgeBasePost(
            $superAdmin->organisation_id,
            knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_INTERNAL),
        );
        $ticket = Ticket::factory()->create(['organisation_id' => $superAdmin->organisation_id]);

        $this->actingAs($superAdmin)
            ->post("/tickets/{$ticket->id}/articles", ['post_id' => $post->id])
            ->assertRedirect();

        $this->assertDatabaseHas('post_ticket', [
            'post_id' => $post->id,
            'ticket_id' => $ticket->id,
            'organisation_id' => $superAdmin->organisation_id,
            'linked_by' => $superAdmin->id,
        ]);
    });

    test('user without permission cannot link an article to a ticket', function () {
        $user = $this->userWithNoPermissions();
        $post = knowledgeBasePost(
            $user->organisation_id,
            knowledgeBaseCategory($user->organisation_id, Category::VISIBILITY_INTERNAL),
        );
        $ticket = Ticket::factory()->create(['organisation_id' => $user->organisation_id]);

        $this->actingAs($user)
            ->post("/tickets/{$ticket->id}/articles", ['post_id' => $post->id])
            ->assertStatus(403);

        $this->assertDatabaseCount('post_ticket', 0);
    });

    test('linking the same article twice leaves one row', function () {
        $superAdmin = $this->superAdminUser();
        $post = knowledgeBasePost(
            $superAdmin->organisation_id,
            knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_INTERNAL),
        );
        $ticket = Ticket::factory()->create(['organisation_id' => $superAdmin->organisation_id]);

        $this->actingAs($superAdmin)->post("/tickets/{$ticket->id}/articles", ['post_id' => $post->id]);
        $this->actingAs($superAdmin)->post("/tickets/{$ticket->id}/articles", ['post_id' => $post->id]);

        $this->assertDatabaseCount('post_ticket', 1);
    });

    test('linking an article from another organisation fails validation', function () {
        $superAdmin = $this->superAdminUser();
        $other = Organisation::factory()->create();
        $foreignPost = Post::factory()->create(['organisation_id' => $other->id]);
        $ticket = Ticket::factory()->create(['organisation_id' => $superAdmin->organisation_id]);

        $this->actingAs($superAdmin)
            ->post("/tickets/{$ticket->id}/articles", ['post_id' => $foreignPost->id])
            ->assertSessionHasErrors(['post_id']);

        $this->assertDatabaseCount('post_ticket', 0);
    });

    test('link fails validation when post_id is missing', function () {
        $superAdmin = $this->superAdminUser();
        $ticket = Ticket::factory()->create(['organisation_id' => $superAdmin->organisation_id]);

        $this->actingAs($superAdmin)
            ->post("/tickets/{$ticket->id}/articles", [])
            ->assertSessionHasErrors(['post_id']);
    });

    test('unauthenticated user cannot link an article', function () {
        $organisation = Organisation::factory()->create();
        $ticket = Ticket::factory()->create(['organisation_id' => $organisation->id]);

        $this->post("/tickets/{$ticket->id}/articles", ['post_id' => 1])
            ->assertRedirect('/login');
    });
});

describe('unlink article from ticket', function () {
    test('user with permission can unlink an article from a ticket', function () {
        $superAdmin = $this->superAdminUser();
        $post = knowledgeBasePost(
            $superAdmin->organisation_id,
            knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_INTERNAL),
        );
        $ticket = Ticket::factory()->create(['organisation_id' => $superAdmin->organisation_id]);

        PostTicket::factory()->between($post, $ticket)->create();

        $this->actingAs($superAdmin)
            ->delete("/tickets/{$ticket->id}/articles/{$post->id}")
            ->assertRedirect();

        $this->assertDatabaseCount('post_ticket', 0);
    });

    test('user without permission cannot unlink an article from a ticket', function () {
        $user = $this->userWithNoPermissions();
        $post = knowledgeBasePost(
            $user->organisation_id,
            knowledgeBaseCategory($user->organisation_id, Category::VISIBILITY_INTERNAL),
        );
        $ticket = Ticket::factory()->create(['organisation_id' => $user->organisation_id]);

        PostTicket::factory()->between($post, $ticket)->create();

        $this->actingAs($user)
            ->delete("/tickets/{$ticket->id}/articles/{$post->id}")
            ->assertStatus(403);

        $this->assertDatabaseCount('post_ticket', 1);
    });
});

describe('post ticket factory', function () {
    test('keeps both ends in the same organisation', function () {
        $link = PostTicket::factory()->create();

        expect($link->post->organisation_id)->toBe($link->ticket->organisation_id)
            ->and($link->organisation_id)->toBe($link->ticket->organisation_id)
            ->and($link->linked_by)->toBeNull();
    });

    test('can record the linking agent', function () {
        $superAdmin = $this->superAdminUser();

        $link = PostTicket::factory()->linkedBy($superAdmin)->create();

        expect($link->linked_by)->toBe($superAdmin->id);
    });
});

describe('post ticket seeder', function () {
    test('links matching records and is repeatable', function () {
        $superAdmin = $this->superAdminUser();
        $post = knowledgeBasePost(
            $superAdmin->organisation_id,
            knowledgeBaseCategory($superAdmin->organisation_id, Category::VISIBILITY_INTERNAL),
            ['title' => 'How to reset your password'],
        );
        $ticket = Ticket::factory()->create([
            'organisation_id' => $superAdmin->organisation_id,
            'title' => 'Unable to log in',
        ]);

        $this->seed(PostTicketSeeder::class);
        $this->seed(PostTicketSeeder::class);

        $this->assertDatabaseCount('post_ticket', 1);
        $this->assertDatabaseHas('post_ticket', [
            'post_id' => $post->id,
            'ticket_id' => $ticket->id,
            'organisation_id' => $superAdmin->organisation_id,
        ]);

        expect($post->fresh()->visibility)->toBe(Post::VISIBILITY_INTERNAL);
    });

    test('skips tickets whose articles do not exist', function () {
        $superAdmin = $this->superAdminUser();
        Ticket::factory()->create([
            'organisation_id' => $superAdmin->organisation_id,
            'title' => 'Unable to log in',
        ]);

        $this->seed(PostTicketSeeder::class);

        $this->assertDatabaseCount('post_ticket', 0);
    });
});
