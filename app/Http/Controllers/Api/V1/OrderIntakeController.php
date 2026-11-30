<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OrderDraft;
use App\Models\OrderSubmission;
use App\Services\OrderIntake\IntakeService;
use Illuminate\Http\Request;

class OrderIntakeController extends Controller
{
    public function __construct(private IntakeService $service) {}

    private function own(Request $r, object $record): void
    {
        abort_unless($record->agent_id === $r->user()->id, 404);
    }

    private function response(array $data, int $status = 200)
    {
        return response()->json(['data' => $data], $status)->header('ETag', '"'.$data['version'].'"');
    }

    public function drafts(Request $r)
    {
        return OrderDraft::where('agent_id', $r->user()->id)->orderByDesc('id')->paginate(25)->through(fn ($d) => $this->service->draftView($d));
    }

    public function draft(Request $r, OrderDraft $draft)
    {
        $this->own($r, $draft);

        return $this->response($this->service->draftView($draft));
    }

    public function storeDraft(Request $r)
    {
        $this->contract($r, ['source_reference', 'source_received_at', 'evidence', 'data']);
        $r->validate(['data' => 'present|array']);

        return $this->response($this->service->draftView($this->service->createDraft($r->user(), $r->all())), 201);
    }

    public function patchDraft(Request $r, OrderDraft $draft)
    {
        $this->contract($r, ['source_reference', 'source_received_at', 'evidence', 'changes']);
        $this->own($r, $draft);
        abort_unless($r->hasHeader('If-Match'), 428, 'If-Match obbligatorio.');
        $r->validate(['changes' => 'required|array']);

        return $this->response($this->service->draftView($this->service->patchDraft($draft, $r->user(), $r->all(), $r->header('If-Match'))));
    }

    public function submissions(Request $r)
    {
        return OrderSubmission::where('agent_id', $r->user()->id)->orderByDesc('id')->paginate(25);
    }

    public function submission(Request $r, OrderSubmission $submission)
    {
        $this->own($r, $submission);

        return $this->response($submission->toArray());
    }

    public function storeSubmission(Request $r)
    {
        $this->contract($r, ['source_reference', 'source_received_at', 'evidence', 'order_id', 'origin_draft_id', 'base_order_version', 'base_context', 'changes']);
        $data = $r->validate(['order_id' => 'required|integer|exists:orders,id', 'origin_draft_id' => 'nullable|integer|exists:order_drafts,id', 'base_order_version' => 'required|string|size:64|regex:/^[a-f0-9]+$/', 'base_context' => 'sometimes|array', 'changes' => 'required|array', 'source_reference' => 'required|string|max:200', 'source_received_at' => 'sometimes|nullable|string', 'evidence' => 'sometimes|array']);

        return $this->response($this->service->createSubmission($r->user(), $data)->toArray(), 201);
    }

    private function contract(Request $request, array $allowed): void
    {
        abort_if(array_diff(array_keys($request->all()), $allowed), 422, 'Campo non previsto nel contratto intake.');
    }
}
