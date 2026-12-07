<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStylistRequest;
use App\Http\Requests\UpdateStylistRequest;
use App\Models\Stylist;
use App\Services\StylistCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StylistController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->canManageStudio(), 403);

        return Inertia::render('Stylists/Index', [
            'stylists' => Stylist::query()
                ->where('is_archived', false)
                ->select(['id', 'name', 'phone', 'specialization'])
                ->orderBy('name')
                ->paginate(15),
            'archivedStylists' => Stylist::query()
                ->where('is_archived', true)
                ->select(['id', 'name', 'phone', 'specialization'])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->canManageStudio(), 403);

        return Inertia::render('Stylists/Create');
    }

    public function edit(Request $request, Stylist $stylist): Response
    {
        abort_unless($request->user()->canManageStudio(), 403);

        return Inertia::render('Stylists/Edit', [
            'stylist' => $stylist->only(['id', 'name', 'phone', 'specialization', 'is_archived']),
        ]);
    }

    public function store(
        StoreStylistRequest $request,
        StylistCatalogService $stylistCatalogService,
    ): RedirectResponse {
        abort_unless($request->user()->canManageStudio(), 403);

        $stylistCatalogService->createStylist($request->validated());

        return to_route('stylists.index')->with('success', 'Stylist added successfully.');
    }

    public function update(
        UpdateStylistRequest $request,
        Stylist $stylist,
        StylistCatalogService $stylistCatalogService,
    ): RedirectResponse {
        abort_unless($request->user()->canManageStudio(), 403);

        $stylistCatalogService->updateStylist($stylist, $request->validated());

        return to_route('stylists.index')->with('success', 'Stylist updated successfully.');
    }

    public function archive(
        Request $request,
        Stylist $stylist,
        StylistCatalogService $stylistCatalogService,
    ): RedirectResponse {
        abort_unless($request->user()->canManageStudio(), 403);

        $stylistCatalogService->archiveStylist($stylist);

        return to_route('stylists.index')->with('success', 'Stylist archived. Existing appointments are kept.');
    }

    public function unarchive(
        Request $request,
        Stylist $stylist,
        StylistCatalogService $stylistCatalogService,
    ): RedirectResponse {
        abort_unless($request->user()->canManageStudio(), 403);

        $stylistCatalogService->unarchiveStylist($stylist);

        return to_route('stylists.index')->with('success', 'Stylist unarchived and available for new bookings.');
    }
}
