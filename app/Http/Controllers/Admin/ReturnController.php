<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateReturnRequest;
use App\Http\Requests\Admin\ProcessReturnRequest;
use App\Http\Resources\ReturnRequestResource;
use App\Models\Admin;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Return requests. Route permissions: returns.view (list, view), returns.create (open a return
 * for an order), returns.update (approve, reject, receive, complete with refund, cancel).
 */
class ReturnController extends Controller
{
    use FlashesToasts;

    /**
     * Relations shown on the return page.
     *
     * @var list<string>
     */
    public const DETAIL = ['order', 'items.orderItem', 'events.admin:id,name', 'payment', 'creditNote:id,return_request_id,number', 'admin:id,name'];

    public function __construct(private readonly ReturnService $returns) {}

    /**
     * Filters: see ReturnRequest::FILTERS.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(ReturnRequest::FILTERS);

        return Inertia::render('Returns/Index', [
            'returns' => ReturnRequestResource::collection(
                ReturnRequest::query()
                    ->filter($filters)
                    ->with(['order:id,order_number,customer_name,customer_email,status,grand_total,amount_paid,amount_refunded', 'items.orderItem'])
                    ->latest('id')
                    ->paginate($this->perPage($request, 20))
                    ->withQueryString()
            ),
            'filters' => $filters,
            'counts' => ReturnRequest::query()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'statuses' => ReturnStatus::options(),
            'reasons' => ReturnReason::options(),
            'types' => ReturnType::options(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function show(Request $request, ReturnRequest $return): Response
    {
        return Inertia::render('Returns/Show', [
            'returnRequest' => (new ReturnRequestResource($return->load(self::DETAIL)))->resolve($request),
            'transitions' => array_map(fn (ReturnStatus $status): array => ['value' => $status->value, 'label' => $status->label()], $return->status->transitions()),
        ]);
    }

    public function store(CreateReturnRequest $request, Order $order): RedirectResponse
    {
        $return = $this->returns->create($order, $request->validated(), null, $this->admin($request));
        $this->toast("Return {$return->return_number} opened.");

        return to_route('admin.returns.show', $return);
    }

    public function approve(ProcessReturnRequest $request, ReturnRequest $return): RedirectResponse
    {
        $this->returns->approve($return, $this->admin($request), $request->validated('note'));
        $this->toast('Return approved.');

        return back();
    }

    public function reject(ProcessReturnRequest $request, ReturnRequest $return): RedirectResponse
    {
        $this->returns->reject($return, $this->admin($request), $request->validated('note'));
        $this->toast('Return rejected.');

        return back();
    }

    public function receive(ProcessReturnRequest $request, ReturnRequest $return): RedirectResponse
    {
        $this->returns->receive($return, $this->admin($request), array_map('intval', $request->validated('restock') ?? []), $request->validated('note'));
        $this->toast('Returned items received.');

        return back();
    }

    public function complete(ProcessReturnRequest $request, ReturnRequest $return): RedirectResponse
    {
        $this->returns->complete($return, $this->admin($request), $request->safe()->only(['amount', 'transaction_id', 'note']));
        $this->toast('Return completed.');

        return back();
    }

    public function cancel(ProcessReturnRequest $request, ReturnRequest $return): RedirectResponse
    {
        $this->returns->cancel($return, $this->admin($request), null, $request->validated('note'));
        $this->toast('Return cancelled.');

        return back();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
