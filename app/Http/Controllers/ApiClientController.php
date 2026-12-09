<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ApiClient;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * API Access (dashboard, Administrators only: the "manage-api-clients" gate on the routes): the partner websites that
 * read the JSON API (routes/api.php), their highest role, and their tokens. See docs/API.md.
 */
class ApiClientController extends Controller
{
    // @desc List the API clients, with the form to create one or replace its token
    // @route GET /api-access
    public function index(Request $request): Response
    {
        return $this->page($request);
    }

    // @desc Create a client (or update it) and give it a new token, shown on this page only, this once
    // @route POST /api-access
    public function store(Request $request): Response
    {
        $validated = $request->validateWithBag('apiClient', [
            'name' => ['required', 'string', 'max:100'],
            'max_role' => ['required', Rule::enum(Role::class)],
        ]);

        $name = trim($validated['name']);
        $token = ApiClient::issueToken($name, Role::from($validated['max_role']));

        // Rendered here rather than flashed and redirected: the token is never written to the session (kept in the
        // database), and can't be shown again. Reloading this page asks to resend the form, which makes another token.
        return $this->page($request, ['name' => $name, 'token' => $token]);
    }

    // @desc Remove a client: its token stops working at once
    // @route DELETE /api-access/{apiClient}
    public function destroy(ApiClient $apiClient): RedirectResponse
    {
        $apiClient->revoke();

        return redirect()->route(__('nav.api-access.name'))
            ->with('status', __('dashboard/api-access/index.revoked', ['name' => $apiClient->name]));
    }

    /**
     * The page, with the token just made when there is one. Never stored by the browser or a proxy (no-store),
     * so the token can't come back from the cache or the Back button.
     */
    private function page(Request $request, ?array $issued = null): Response
    {
        $clients = ApiClient::with(['tokens' => fn ($query) => $query->latest()])->orderBy('name')->get();

        return response()
            ->view('pages.dashboards.api-access', ['user' => $request->user(), 'clients' => $clients, 'issued' => $issued])
            ->header('Cache-Control', 'no-store, private');
    }
}
