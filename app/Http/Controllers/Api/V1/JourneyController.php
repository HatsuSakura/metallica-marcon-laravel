<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Journey;
use App\Support\AgentApi\Representation;
use Illuminate\Http\Request;

class JourneyController extends Controller
{
    public function __construct(private Representation $view) {}

    public function index(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|in:creato,attivo,eseguito,chiuso', 'per_page' => 'nullable|integer|min:1|max:100']);

        return Journey::query()->when(isset($f['status']), fn ($q) => $q->where('status', $f['status']))->orderByDesc('id')->paginate($f['per_page'] ?? 25)->through(fn ($j) => $this->view->journey($j));
    }

    public function show(Journey $journey)
    {
        $data = $this->view->journey($journey);

        return response()->json(['data' => $data])->header('ETag', '"'.$data['version'].'"');
    }
}
