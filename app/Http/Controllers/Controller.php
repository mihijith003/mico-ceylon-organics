<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /** Run a state change and answer as JSON; a refused change comes back as 422 with its reason. */
    protected function respondToAction(callable $change, string $success)
    {
        try {
            $change();
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => $success]);
    }

    /** Active / inactive badge used by the master lists. */
    protected function activeBadge(bool $active): string
    {
        return $active
            ? '<span class="badge badge-success px-2 py-1">Active</span>'
            : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';
    }

    /** Edit and activate/deactivate buttons used by the modal master lists. */
    protected function rowActions(int $id, bool $active): string
    {
        return '<div class="btn-group btn-group-sm">'
            . '<button class="btn btn-outline-primary btn-sm btn-edit" data-id="' . $id . '" title="Edit"><i class="fas fa-edit"></i></button>'
            . '<button class="btn btn-outline-' . ($active ? 'warning' : 'success') . ' btn-sm btn-toggle" data-id="' . $id . '" title="' . ($active ? 'Deactivate' : 'Activate') . '">'
            . '<i class="fas fa-' . ($active ? 'ban' : 'check') . '"></i></button>'
            . '</div>';
    }
}
