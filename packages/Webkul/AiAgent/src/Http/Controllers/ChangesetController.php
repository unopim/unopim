<?php

namespace Webkul\AiAgent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Webkul\AiAgent\DataGrids\Changeset\ChangesetDataGrid;

class ChangesetController extends Controller
{
    /**
     * List the changes AI made to the catalog, with an undo for each applied one.
     */
    public function index(): View|JsonResponse
    {
        if (request()->ajax()) {
            return resolve(ChangesetDataGrid::class)->toJson();
        }

        return view('ai-agent::changesets.index');
    }
}
