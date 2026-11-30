<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\AgentApi\Representation;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private Representation $view) {}

    public function index(Request $request)
    {
        $f = $request->validate(['customer_id' => 'nullable|integer', 'status' => 'nullable|in:creato,pronto,pianificato,eseguito,scaricato,chiuso', 'per_page' => 'nullable|integer|min:1|max:100']);

        return Order::query()->when(isset($f['customer_id']), fn ($q) => $q->where('customer_id', $f['customer_id']))
            ->when(isset($f['status']), fn ($q) => $q->where('status', $f['status']))->orderByDesc('id')
            ->paginate($f['per_page'] ?? 25)->through(fn ($order) => $this->view->order($order));
    }

    public function show(Order $order)
    {
        $data = $this->view->order($order);

        return response()->json(['data' => $data])->header('ETag', '"'.$data['version'].'"');
    }

    public function items(Order $order)
    {
        $data = $this->view->order($order);

        return response()->json(['data' => $data['items'], 'order_version' => $data['version']])->header('ETag', '"'.$data['version'].'"');
    }

    public function showItem(Order $order, int $item)
    {
        $data = $this->view->order($order);
        $found = collect($data['items'])->firstWhere('id', $item);
        abort_unless($found, 404);

        return response()->json(['data' => $found, 'order_version' => $data['version']])->header('ETag', '"'.$data['version'].'"');
    }
}
