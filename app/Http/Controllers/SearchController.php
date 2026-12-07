<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Search\SearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /**
     * Minimum number of characters before a search is run.
     */
    private const MINIMUM_TERM_LENGTH = 2;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly SearchService $search,
    ) {}

    /**
     * Search across users, companies, contacts, orders and deals.
     *
     * Validates the search term before passing it to the SearchService,
     * which scopes the results to what the authenticated user may see.
     *
     * Returns empty result sets when the search term is shorter than two
     * characters to avoid unnecessary database queries.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => [
                'nullable',
                'string',
                'max:100',
            ],
        ]);

        $term = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($term) < self::MINIMUM_TERM_LENGTH) {
            return response()->json([
                'users' => [],
                'companies' => [],
                'contacts' => [],
                'orders' => [],
                'deals' => [],
            ]);
        }

        return response()->json(
            $this->search->search(
                $request->user(),
                $term
            )
        );
    }
}
