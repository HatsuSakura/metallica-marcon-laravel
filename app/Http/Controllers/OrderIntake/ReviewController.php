<?php

namespace App\Http\Controllers\OrderIntake;

use App\Http\Controllers\Controller;
use App\Models\CerCode;
use App\Models\Customer;
use App\Models\Holder;
use App\Models\Order;
use App\Models\OrderDraft;
use App\Models\OrderSubmission;
use App\Models\Site;
use App\Models\Warehouse;
use App\Services\OrderIntake\IntakePayload;
use App\Services\OrderIntake\IntakeService;
use App\Support\AgentApi\Representation;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ReviewController extends Controller
{
    public function __construct(private IntakeService $service) {}

    public function index(Request $r)
    {
        $f = $r->validate(['tab' => 'nullable|in:drafts,submissions', 'status' => 'nullable|in:pending,all,handled', 'search' => 'nullable|string|max:200', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $draft = ($f['tab'] ?? 'drafts') === 'drafts';
        $query = $draft ? OrderDraft::with('customer') : OrderSubmission::with('order.customer');
        $status = $f['status'] ?? 'pending';
        if ($status !== 'all') {
            $draft ? ($status === 'pending' ? $query->whereNull('order_id') : $query->whereNotNull('order_id')) : $query->where('status', $status);
        }
        if (! empty($f['from'])) {
            $query->whereDate('created_at', '>=', $f['from']);
        }
        if (! empty($f['to'])) {
            $query->whereDate('created_at', '<=', $f['to']);
        }
        if (! empty($f['search'])) {
            $ids = Customer::where('company_name', 'like', '%'.$f['search'].'%')->pluck('id');
            $draft ? $query->whereIn('customer_id', $ids) : $query->whereIn('order_id', Order::whereIn('customer_id', $ids)->select('id'));
        }
        $records = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)->withQueryString()->through(function ($record) use ($draft) {
            $customer = $draft ? $record->customer : $record->order?->customer;

            return ['id' => $record->id, 'order_id' => $record->order_id, 'status' => $record->status, 'updated_at' => $record->updated_at, 'customer' => $customer?->company_name, 'missing' => $draft ? count($this->service->draftView($record)['validation']['missing_fields']) : null];
        });

        return inertia('OrderIntake/Index', ['records' => $records, 'filters' => $f, 'counts' => $this->service->counts()]);
    }

    public function draft(Request $request, OrderDraft $draft)
    {
        if ($request->wantsJson()) {
            return response()->json(['version' => $draft->version]);
        }

        return inertia('OrderIntake/Draft', ['draft' => $this->service->draftView($draft), 'references' => $this->references(), 'requirements' => app(IntakePayload::class)->requirements(), 'selectedSite' => $draft->payload['site_id'] ? $this->siteData(Site::find($draft->payload['site_id'])) : null]);
    }

    public function saveDraft(Request $r, OrderDraft $draft)
    {
        $input = $r->validate(['version' => 'required|integer', 'data' => 'required|array', 'promote' => 'sometimes|boolean']);
        $this->command($r, fn () => $this->service->saveDraft($draft, $r->user(), $input, $input['promote'] ?? false));

        return back()->with('success', ($input['promote'] ?? false) ? 'Ordine creato dalla bozza.' : 'Bozza salvata.');
    }

    public function submission(Request $request, OrderSubmission $submission)
    {
        $order = Order::find($submission->order_id);
        $current = $order ? app(Representation::class)->order($order) : null;
        $latest = OrderSubmission::where('order_id', $submission->order_id)->max('id');
        if ($request->wantsJson()) {
            return response()->json(['version' => $submission->version, 'orderVersion' => $current['version'] ?? null, 'latestSubmissionId' => $latest])->header('Cache-Control', 'private, no-store');
        }

        return inertia('OrderIntake/Submission', ['submission' => $submission, 'current' => $current, 'latestSubmissionId' => $latest, 'references' => $this->references()]);
    }

    public function decide(Request $r, OrderSubmission $submission)
    {
        $input = $r->validate(['version' => 'required|integer', 'current_order_version' => 'nullable|string|max:64', 'reconciled' => 'sometimes|boolean', 'save_only' => 'sometimes|boolean', 'decisions' => 'required|array|max:100', 'decisions.*' => 'array:decision,values', 'decisions.*.decision' => 'required|in:pending,accept,reject,correct', 'decisions.*.values' => 'sometimes|array']);
        $this->command($r, fn () => $this->service->decide($submission, $r->user(), $input, $input['save_only'] ?? false));

        return back()->with('success', ($input['save_only'] ?? false) ? 'Review salvata senza applicare modifiche.' : 'Decisioni registrate.');
    }

    private function command(Request $request, \Closure $action): mixed
    {
        abort_if(strlen($request->getContent()) > 262144, 413, 'Modulo troppo grande.');
        try {
            return $action();
        } catch (HttpResponseException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }
            throw ValidationException::withMessages(['review' => json_decode($e->getResponse()->getContent(), true)['message'] ?? 'Richiesta modificata: rileggi i dati.']);
        } catch (HttpExceptionInterface $e) {
            if ($request->expectsJson() || $e->getStatusCode() !== 409) {
                throw $e;
            }
            throw ValidationException::withMessages(['review' => $e->getMessage()]);
        }
    }

    public function siteContext(Site $site)
    {
        return response()->json(['site' => $this->siteData($site)])->header('Cache-Control', 'private, no-store');
    }

    private function siteData(?Site $site): ?array
    {
        return $site?->load(['customer.seller', 'internalContacts', 'timetable'])->toArray();
    }

    private function references(): array
    {
        return ['customers' => Customer::orderBy('company_name')->get(['id', 'company_name']), 'sites' => Site::orderBy('name')->get(['id', 'customer_id', 'name']), 'cer_codes' => CerCode::orderBy('code')->get(['id', 'code', 'description', 'is_dangerous', 'is_active']), 'holders' => Holder::orderBy('name')->get(['id', 'name', 'is_custom']), 'warehouses' => Warehouse::orderBy('name')->get(['id', 'name'])];
    }
}
