<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Organisation;
use App\Models\Post;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Multitenancy\Models\Tenant;

uses(LazilyRefreshDatabase::class);

function helpTenantId(): int
{
    $tenant = Tenant::current();

    if ($tenant === null) {
        throw new RuntimeException('No current organisation in this test.');
    }

    return (int) $tenant->id;
}

function helpOrganisation(): Organisation
{
    $organisation = Organisation::current();

    if ($organisation === null) {
        throw new RuntimeException('No current organisation in this test.');
    }

    $slug = (string) $organisation->slug;

    if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
        $organisation->forceFill(['slug' => 'help-test-'.$organisation->id])->save();
    }

    return $organisation;
}

function helpCategory(string $visibility = Category::VISIBILITY_PUBLIC, ?string $name = null): Category
{
    return Category::factory()->create([
        'organisation_id' => helpTenantId(),
        'name' => $name ?? 'Category '.Str::random(8),
        'visibility' => $visibility,
    ]);
}

/**
 * Create an article that is public and published, unless overridden.
 *
 * @param  array<string, mixed>  $attributes
 */
function helpPost(array $attributes = [], ?Category $category = null, bool $withCategory = true): Post
{
    $post = Post::factory()->create(array_merge([
        'organisation_id' => helpTenantId(),
        'title' => 'Reset your password',
        'description' => '<p>Follow the steps.</p>',
        'slug' => 'article-'.Str::lower(Str::random(8)),
        'visibility' => Post::VISIBILITY_PUBLIC,
        'published_at' => now()->subMinute(),
        'is_faq' => false,
    ], $attributes));

    if ($withCategory) {
        $post->categories()->attach(($category ?? helpCategory())->id);
    }

    return $post;
}

describe('help centre article', function () {
    test('a guest can read a public published article', function () {
        $organisation = helpOrganisation();
        helpPost(['title' => 'Reset your password', 'slug' => 'reset-your-password']);

        $this->get("/help/{$organisation->slug}/reset-your-password")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Help/Show')
                ->where('article.title', 'Reset your password')
                ->where('article.slug', 'reset-your-password')
                ->where('organisation.slug', $organisation->slug)
                ->etc());
    });

    test('an internal article returns 404', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'staff-only', 'visibility' => Post::VISIBILITY_INTERNAL]);

        $this->get("/help/{$organisation->slug}/staff-only")->assertNotFound();
    });

    test('an unpublished article returns 404', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'draft', 'published_at' => null]);

        $this->get("/help/{$organisation->slug}/draft")->assertNotFound();
    });

    test('an article scheduled for the future returns 404', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'later', 'published_at' => now()->addDay()]);

        $this->get("/help/{$organisation->slug}/later")->assertNotFound();
    });

    test('an article in an internal category returns 404', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'hidden'], helpCategory(Category::VISIBILITY_INTERNAL));

        $this->get("/help/{$organisation->slug}/hidden")->assertNotFound();
    });

    test('an article with no category returns 404', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'orphan'], withCategory: false);

        $this->get("/help/{$organisation->slug}/orphan")->assertNotFound();
    });

    test('another organisation\'s article is 404 under this organisation\'s slug', function () {
        $organisation = helpOrganisation();
        $other = Organisation::factory()->create(['slug' => 'other-help-org']);

        $other->execute(fn () => helpPost(['slug' => 'other-article']));

        $this->get("/help/{$organisation->slug}/other-article")->assertNotFound();
        $this->get('/help/other-help-org/other-article')->assertOk();
    });

    test('an unknown organisation slug returns 404', function () {
        $this->get('/help/does-not-exist')->assertNotFound();
        $this->get('/help/does-not-exist/anything')->assertNotFound();
    });

    test('script and iframe markup is stripped from the body', function () {
        $organisation = helpOrganisation();
        helpPost([
            'slug' => 'unsafe',
            'description' => '<p>Hello</p><script>alert(1)</script><iframe src="https://evil.test"></iframe>',
        ]);

        $this->get("/help/{$organisation->slug}/unsafe")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('article.body', fn (string $body) => str_contains($body, 'Hello')
                    && ! str_contains($body, '<script')
                    && ! str_contains($body, '<iframe'))
                ->etc());
    });
});

describe('help centre home', function () {
    test('lists only public categories and articles', function () {
        $organisation = helpOrganisation();
        $billing = helpCategory(Category::VISIBILITY_PUBLIC, 'Billing');

        helpPost(['title' => 'Find an invoice', 'slug' => 'find-an-invoice'], $billing);
        helpPost(['title' => 'Internal note', 'slug' => 'internal-note', 'visibility' => Post::VISIBILITY_INTERNAL], $billing);
        helpPost(['title' => 'Staff only', 'slug' => 'staff-only'], helpCategory(Category::VISIBILITY_INTERNAL, 'Staff'));

        $this->get("/help/{$organisation->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Help/Index')
                ->has('categories', 1)
                ->where('categories.0.name', 'Billing')
                ->has('categories.0.posts', 1)
                ->where('categories.0.posts.0.title', 'Find an invoice')
                ->etc());
    });

    test('lists FAQ articles separately', function () {
        $organisation = helpOrganisation();
        helpPost(['title' => 'How do I pay?', 'slug' => 'how-do-i-pay', 'is_faq' => true]);
        helpPost(['title' => 'Plain article', 'slug' => 'plain-article', 'is_faq' => false]);

        $this->get("/help/{$organisation->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('faqs', 1)
                ->where('faqs.0.title', 'How do I pay?')
                ->etc());
    });
});

describe('help centre search', function () {
    test('finds public articles by title', function () {
        $organisation = helpOrganisation();
        helpPost(['title' => 'Reset your password', 'slug' => 'reset-your-password']);
        helpPost(['title' => 'Unrelated article', 'slug' => 'unrelated']);

        $this->get("/help/{$organisation->slug}/search?q=password")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Help/Search')
                ->has('results.data', 1)
                ->where('results.data.0.title', 'Reset your password')
                ->etc());
    });

    test('never returns internal articles', function () {
        $organisation = helpOrganisation();
        helpPost(['title' => 'Password policy', 'slug' => 'password-policy', 'visibility' => Post::VISIBILITY_INTERNAL]);

        $this->get("/help/{$organisation->slug}/search?q=password")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('results.data', 0)->etc());
    });

    test('a percent sign in the search term is matched literally', function () {
        $organisation = helpOrganisation();
        helpPost(['title' => 'Alpha guide', 'slug' => 'alpha-guide']);
        helpPost(['title' => 'Plan al% rule', 'slug' => 'plan-rule']);

        $this->get("/help/{$organisation->slug}/search?q=al%25")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('results.data', 1)
                ->where('results.data.0.title', 'Plan al% rule')
                ->etc());
    });

    test('a term that is too short redirects to the help centre home', function () {
        $organisation = helpOrganisation();

        $this->get("/help/{$organisation->slug}/search?q=a")
            ->assertRedirect("/help/{$organisation->slug}");
    });

    test('a missing term redirects to the help centre home', function () {
        $organisation = helpOrganisation();

        $this->get("/help/{$organisation->slug}/search")
            ->assertRedirect("/help/{$organisation->slug}");
    });
});

describe('help centre votes', function () {
    test('records a helpful vote', function () {
        $organisation = helpOrganisation();
        $post = helpPost(['slug' => 'voting']);

        $this->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => true])
            ->assertOk()
            ->assertJson(['ok' => true]);

        expect($post->refresh()->helpful_count)->toBe(1)
            ->and($post->unhelpful_count)->toBe(0);
    });

    test('records a not helpful vote', function () {
        $organisation = helpOrganisation();
        $post = helpPost(['slug' => 'voting']);

        $this->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => false])
            ->assertOk();

        expect($post->refresh()->unhelpful_count)->toBe(1)
            ->and($post->helpful_count)->toBe(0);
    });

    test('a repeat vote from the same address does not increase the count', function () {
        $organisation = helpOrganisation();
        $post = helpPost(['slug' => 'voting']);

        $this->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => true])->assertOk();
        $this->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => true])
            ->assertOk()
            ->assertJson(['ok' => true]);

        expect($post->refresh()->helpful_count)->toBe(1);
    });

    test('a vote from a different address is counted', function () {
        $organisation = helpOrganisation();
        $post = helpPost(['slug' => 'voting']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => true])
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => true])
            ->assertOk();

        expect($post->refresh()->helpful_count)->toBe(2);
    });

    test('the eleventh vote request in a minute is throttled and returns JSON', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'voting']);

        foreach (range(1, 10) as $attempt) {
            $this->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => true])->assertOk();
        }

        $this->postJson("/help/{$organisation->slug}/voting/feedback", ['helpful' => true])
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    });

    test('rejects a vote without a helpful value', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'voting']);

        $this->postJson("/help/{$organisation->slug}/voting/feedback", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['helpful']);
    });

    test('cannot vote on an internal article', function () {
        $organisation = helpOrganisation();
        $post = helpPost(['slug' => 'staff-only', 'visibility' => Post::VISIBILITY_INTERNAL]);

        $this->postJson("/help/{$organisation->slug}/staff-only/feedback", ['helpful' => true])
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        expect($post->refresh()->helpful_count)->toBe(0);
    });
});

describe('help centre responses', function () {
    test('security headers are present', function () {
        $organisation = helpOrganisation();
        helpPost(['slug' => 'secure']);

        $response = $this->get("/help/{$organisation->slug}/secure")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Robots-Tag');

        $policy = (string) $response->headers->get('Content-Security-Policy');

        expect($policy)->toContain("default-src 'self'")
            ->and($policy)->toContain("frame-ancestors 'none'")
            ->and($policy)->toContain("'nonce-");
    });

    test('security headers are present on a 404 for an unknown article', function () {
        $organisation = helpOrganisation();

        $this->get("/help/{$organisation->slug}/missing")
            ->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    });

    test('an organisation that opts out of indexing sends noindex', function () {
        $organisation = helpOrganisation();
        $organisation->forceFill(['help_centre_noindex' => true])->save();
        helpPost(['slug' => 'secure']);

        $this->get("/help/{$organisation->slug}/secure")
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page
                ->where('organisation.noindex', true)
                ->etc());
    });

    test('the previous tenant is restored after a help request', function () {
        $organisation = helpOrganisation();
        Organisation::factory()->create(['slug' => 'restore-help-org']);

        $this->get('/help/restore-help-org')->assertOk();

        expect(Tenant::current()?->id)->toBe($organisation->id);
    });
});
