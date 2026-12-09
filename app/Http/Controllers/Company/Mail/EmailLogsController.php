<?php

namespace App\Http\Controllers\Company\Mail;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Estimate;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailLogsController extends Controller
{
    /**
     * Emails sent for one invoice or estimate with their delivery status.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:invoice,estimate'],
            'id' => ['required', 'integer'],
        ]);

        $class = $data['type'] === 'invoice' ? Invoice::class : Estimate::class;
        $document = $class::query()->whereCompany()->findOrFail($data['id']);

        $this->authorize('view', $document);

        $logs = EmailLog::query()
            ->where('mailable_type', $class)
            ->where('mailable_id', $document->id)
            ->latest('id')
            ->get(['id', 'to', 'cc', 'bcc', 'subject', 'delivery_status', 'delivery_detail', 'delivery_updated_at', 'provider', 'created_at']);

        return response()->json(['data' => $logs]);
    }
}
