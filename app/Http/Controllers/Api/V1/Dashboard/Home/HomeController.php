<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Home;

use App\Enum\SalesOrderStatusEnum;
use App\Enum\TicketStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SalesTickets\SalesParticipantResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\ReceivedByOption;
use App\Models\SalesOrder;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Services\V1\Dashboard\BranchScopeService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = [];

        $shouldFilterByBranch = BranchScopeService::shouldFilterByBranch($user);
        $currentBranchId = BranchScopeService::getCurrentBranchId($user);

        // Card: Number of Clients
        if ($user->hasPermissionTo('customer-show')) {
            $customersQuery = Customer::query();
            if ($shouldFilterByBranch) {
                $customersQuery->whereHas('branches', function ($q) use ($currentBranchId) {
                    $q->where('biolab_branch_id', $currentBranchId);
                });
            }
            $data['customers_count'] = $customersQuery->count();
        }

        // Card: Number of Engineers
        if ($user->hasPermissionTo('engineer-show')) {
            $engineersQuery = Engineer::query();
            if ($shouldFilterByBranch) {
                $engineersQuery->whereHas('branches', function ($q) use ($currentBranchId) {
                    $q->where('branch_id', $currentBranchId);
                });
            }
            $data['engineers_count'] = $engineersQuery->count();
        }

        // Card: Completed Maintenance Tickets
        if ($user->hasPermissionTo('ticket-show')) {
            $completedTicketsQuery = Ticket::query()
                ->where('status', TicketStatusEnum::COMPLETE);
            BranchScopeService::applyBranchScope($completedTicketsQuery, $user, 'assigned_branch_id');
            $data['completed_tickets_count'] = $completedTicketsQuery->count();
        }

        // Card: Incomplete Maintenance Tickets
        if ($user->hasPermissionTo('ticket-show')) {
            $incompleteTicketsQuery = Ticket::query()
                ->where('status', TicketStatusEnum::INCOMPLETE);
            BranchScopeService::applyBranchScope($incompleteTicketsQuery, $user, 'assigned_branch_id');
            $data['incomplete_tickets_count'] = $incompleteTicketsQuery->count();
        }

        // Card: Completed Sales Orders
        if ($user->hasPermissionTo('sales-ticket-show')) {
            $completedSalesOrdersQuery = SalesOrder::query()
                ->where('status', SalesOrderStatusEnum::DELIVERED);
            BranchScopeService::applyBranchScope($completedSalesOrdersQuery, $user, 'branch_id');
            $data['completed_sales_orders_count'] = $completedSalesOrdersQuery->count();
        }

        // Card: Incomplete Sales Orders (all statuses except DELIVERED and CANCELLED)
        if ($user->hasPermissionTo('sales-ticket-show')) {
            $incompleteSalesOrdersQuery = SalesOrder::query()
                ->whereNotIn('status', [SalesOrderStatusEnum::DELIVERED, SalesOrderStatusEnum::CANCELLED]);
            BranchScopeService::applyBranchScope($incompleteSalesOrdersQuery, $user, 'branch_id');
            $data['incomplete_sales_orders_count'] = $incompleteSalesOrdersQuery->count();
        }

        // Flow Chart: Top Equipment with Maintenance Requests
        if ($user->hasPermissionTo('ticket-show')) {
            $equipmentQuery = ProductSerial::query()
                ->select('product_serials.id', 'product_serials.serial_number', 'products.name_ar', 'products.name_en', 'products.model')
                ->join('products', 'product_serials.product_id', '=', 'products.id')
                ->join('tickets', 'tickets.product_serial_id', '=', 'product_serials.id')
                ->selectRaw('COUNT(tickets.id) as tickets_count')
                ->groupBy('product_serials.id', 'product_serials.serial_number', 'products.name_ar', 'products.name_en', 'products.model')
                ->orderByDesc('tickets_count')
                ->limit(10);

            if ($shouldFilterByBranch) {
                $equipmentQuery->where('tickets.assigned_branch_id', $currentBranchId);
            }

            $data['top_equipment'] = $equipmentQuery->get()->map(function ($item) {
                return [
                    'id' => $item->id,
                    'serial_number' => $item->serial_number,
                    'display_label' => $item->serial_number ?: '#'.$item->id,
                    'product_name_ar' => $item->name_ar,
                    'product_name_en' => $item->name_en,
                    'model' => $item->model,
                    'tickets_count' => $item->tickets_count,
                ];
            });
        }

        // Flow Chart: Top Branches with Maintenance Requests
        if ($user->hasPermissionTo('ticket-show')) {
            $branchesQuery = Branch::query()
                ->select('branches.id', 'branches.name_ar', 'branches.name_en')
                ->join('tickets', 'tickets.assigned_branch_id', '=', 'branches.id')
                ->selectRaw('COUNT(tickets.id) as tickets_count')
                ->groupBy('branches.id', 'branches.name_ar', 'branches.name_en')
                ->orderByDesc('tickets_count')
                ->limit(10);

            if ($shouldFilterByBranch) {
                $branchesQuery->where('branches.id', $currentBranchId);
            }

            $data['top_branches'] = $branchesQuery->get()->map(function ($item) {
                return [
                    'id' => $item->id,
                    'name_ar' => $item->name_ar,
                    'name_en' => $item->name_en,
                    'tickets_count' => $item->tickets_count,
                ];
            });
        }

        // Flow Chart: Top Engineers with Maintenance Requests
        if ($user->hasPermissionTo('engineer-show') && $user->hasPermissionTo('ticket-show')) {
            $engineersQuery = Engineer::query()
                ->select('engineers.id')
                ->join('employees', function ($join) {
                    $join->on('employees.employable_id', '=', 'engineers.id')
                        ->where('employees.employable_type', '=', Engineer::class);
                })
                ->select('employees.name as engineer_name')
                ->join('tickets', 'tickets.assigned_engineer_id', '=', 'engineers.id')
                ->selectRaw('COUNT(tickets.id) as tickets_count')
                ->groupBy('engineers.id', 'employees.name')
                ->orderByDesc('tickets_count')
                ->limit(10);

            if ($shouldFilterByBranch) {
                $engineersQuery->whereHas('branches', function ($q) use ($currentBranchId) {
                    $q->where('branch_id', $currentBranchId);
                });
            }

            $data['top_engineers'] = $engineersQuery->get()->map(function ($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->engineer_name,
                    'tickets_count' => $item->tickets_count,
                ];
            });
        }

        // Flow Chart: Received By Options with Orders Count
        if ($user->hasPermissionTo('ticket-show')) {
            // Get all active received_by_options
            $receivedByOptionsQuery = ReceivedByOption::query()
                ->where('is_active', true)
                ->orderByRaw('COALESCE(sort, 999999) ASC')
                ->orderBy('id');

            $receivedByOptions = $receivedByOptionsQuery->get();

            // Count orders (ticket visits) for each received_by_option
            $data['received_by_options_stats'] = $receivedByOptions->map(function ($option) use ($shouldFilterByBranch, $currentBranchId) {
                $countQuery = TicketReportForm::query()
                    ->whereJsonContains('received_by', $option->id);

                // Filter by user's branches through ticket visits
                if ($shouldFilterByBranch) {
                    $countQuery->whereHas('ticketVisit.ticket', function ($q) use ($currentBranchId) {
                        $q->where('assigned_branch_id', $currentBranchId);
                    });
                }

                $ordersCount = $countQuery->count();

                return [
                    'id' => $option->id,
                    'label_ar' => $option->options_ar ?? $option->options ?? '',
                    'label_en' => $option->options_en ?? $option->options ?? '',
                    'label' => $option->options, // Locale-aware
                    'orders_count' => (int) $ordersCount,
                ];
            })->sortByDesc('orders_count')->values();

            // Keep top_actions for backward compatibility (empty array)
            $data['top_actions'] = [];
        }

        // Recent Maintenance Tickets (Last 10)
        if ($user->hasPermissionTo('ticket-show')) {
            $recentTicketsQuery = Ticket::query()
                ->with(['customer.employee', 'assignedBranch', 'assignedEngineer.employee'])
                ->orderByDesc('id')
                ->limit(10);

            BranchScopeService::applyBranchScope($recentTicketsQuery, $user, 'assigned_branch_id');

            $data['recent_tickets'] = $recentTicketsQuery->get()->map(function ($ticket) {
                return [
                    'id' => $ticket->id,
                    'status' => $ticket->status->value,
                    'customer' => [
                        'id' => $ticket->customer?->id,
                        'name_ar' => $ticket->customer?->employee?->name,
                        'name_en' => $ticket->customer?->employee?->name,
                    ],
                    'created_at' => $ticket->created_at?->toISOString(),
                ];
            });
        }

        // Recent Sales Tickets (Last 10)
        if ($user->hasPermissionTo('sales-ticket-show')) {
            $recentSalesTicketsQuery = SalesOrder::query()
                ->withParticipants()
                ->orderByDesc('id')
                ->limit(10);

            BranchScopeService::applyBranchScope($recentSalesTicketsQuery, $user, 'branch_id');

            $data['recent_sales_tickets'] = $recentSalesTicketsQuery->get()->map(function ($order) {
                $currentAssignee = $order->resolveCurrentAssignee();

                return [
                    'id' => $order->id,
                    'code' => $order->code,
                    'status' => $order->status->value,
                    'customer' => [
                        'id' => $order->customer?->id,
                        'name_ar' => $order->customer?->employee?->name,
                        'name_en' => $order->customer?->employee?->name,
                    ],
                    // Widget-scoped: only the current assignee is added here.
                    // The full participant list and timeline belong on the
                    // Sales Ticket detail endpoint, not a dashboard widget.
                    'current_stage' => $order->status->value,
                    'current_assignee' => $currentAssignee ? [
                        'id' => $currentAssignee['model']->getKey(),
                        'name' => SalesParticipantResource::resolveName($currentAssignee['model']),
                        'type' => $currentAssignee['type'],
                        'role' => $currentAssignee['role'],
                    ] : null,
                    'requested_at' => $order->requested_at?->toISOString() ?? $order->created_at?->toISOString(),
                ];
            });
        }

        return $this->apiResponse(
            'success',
            null,
            null,
            $data,
            200
        );
    }
}
