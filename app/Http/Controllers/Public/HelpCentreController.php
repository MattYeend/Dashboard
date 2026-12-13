<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Actions\Posts\RecordArticleVote;
use App\Http\Controllers\Controller;
use App\Http\Requests\Help\ArticleFeedbackRequest;
use App\Http\Requests\Help\HelpCentreSearchRequest;
use App\Services\Posts\HelpCentreQueryService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Mews\Purifier\Facades\Purifier;

class HelpCentreController extends Controller
{
    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly HelpCentreQueryService $query,
    ) {}

    /**
     * Display the help centre home page.
     *
     * Lists the FAQs and the public categories with their articles.
     */
    public function index(): Response
    {
        return Inertia::render(
            'Help/Index',
            [
                'categories' => $this->query->categories(),
                'faqs' => $this->query->faqs(),
            ]
        );
    }

    /**
     * Search the public articles.
     *
     * Validation is handled upstream by HelpCentreSearchRequest.
     */
    public function search(HelpCentreSearchRequest $request): Response
    {
        $term = (string) $request->validated('q');

        return Inertia::render(
            'Help/Search',
            [
                'term' => $term,
                'results' => $this->query->search($term),
            ]
        );
    }

    /**
     * Display one public article.
     *
     * The body is purified again here with the strict 'help' profile, as
     * defence in depth on top of the purification done when it was saved.
     */
    public function show(string $organisation, string $slug): Response
    {
        $post = $this->query->find($slug);

        return Inertia::render(
            'Help/Show',
            [
                'article' => [
                    'title' => $post->title,
                    'slug' => $post->slug,
                    'body' => Purifier::clean((string) $post->description, 'help'),
                    'published_at' => $post->published_at?->toIso8601String(),
                ],
            ]
        );
    }

    /**
     * Record a helpful or not helpful vote for an article.
     *
     * The response is the same whether or not the vote was counted, so it
     * cannot be used to tell if a visitor has already voted.
     */
    public function feedback(
        ArticleFeedbackRequest $request,
        string $organisation,
        string $slug,
        RecordArticleVote $recordVote
    ): JsonResponse {
        $post = $this->query->find($slug);

        $recordVote(
            $post,
            $request->boolean('helpful'),
            $request->ip()
        );

        return response()->json(['ok' => true]);
    }
}
