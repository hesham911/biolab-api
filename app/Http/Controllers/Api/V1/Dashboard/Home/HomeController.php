<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Home;

use App\Enum\SalesOrderStatusEnum;
use App\Enum\TicketStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\SalesOrder;
use App\Models\Ticket;
use App\Models\TicketReportForm;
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

        // Get user's branch IDs for filtering
        $userBranchIds = $user->branches()->pluck('branch_id');
        $isSuperAdmin = $userBranchIds->isEmpty();

        // Card: Number of Clients
        if ($user->hasPermissionTo('customer-show')) {
            $customersQuery = Customer::query();
            if (! $isSuperAdmin) {
                $customersQuery->whereHas('branches', function ($q) use ($userBranchIds) {
                    $q->whereIn('branch_id', $userBranchIds);
                });
            }
            $data['customers_count'] = $customersQuery->count();
        }

        // Card: Number of Engineers
        if ($user->hasPermissionTo('engineer-show')) {
            $engineersQuery = Engineer::query();
            if (! $isSuperAdmin) {
                $engineersQuery->whereHas('branches', function ($q) use ($userBranchIds) {
                    $q->whereIn('branch_id', $userBranchIds);
                });
            }
            $data['engineers_count'] = $engineersQuery->count();
        }

        // Card: Completed Maintenance Tickets
        if ($user->hasPermissionTo('ticket-show')) {
            $completedTicketsQuery = Ticket::query()
                ->where('status', TicketStatusEnum::COMPLETE);
            if (! $isSuperAdmin) {
                $completedTicketsQuery->whereIn('assigned_branch_id', $userBranchIds);
            }
            $data['completed_tickets_count'] = $completedTicketsQuery->count();
        }

        // Card: Incomplete Maintenance Tickets
        if ($user->hasPermissionTo('ticket-show')) {
            $incompleteTicketsQuery = Ticket::query()
                ->where('status', TicketStatusEnum::INCOMPLETE);
            if (! $isSuperAdmin) {
                $incompleteTicketsQuery->whereIn('assigned_branch_id', $userBranchIds);
            }
            $data['incomplete_tickets_count'] = $incompleteTicketsQuery->count();
        }

        // Card: Completed Sales Orders
        if ($user->hasPermissionTo('sales-ticket-show')) {
            $completedSalesOrdersQuery = SalesOrder::query()
                ->where('status', SalesOrderStatusEnum::DELIVERED);
            if (! $isSuperAdmin) {
                $completedSalesOrdersQuery->whereIn('branch_id', $userBranchIds);
            }
            $data['completed_sales_orders_count'] = $completedSalesOrdersQuery->count();
        }

        // Card: Incomplete Sales Orders (all statuses except DELIVERED and CANCELLED)
        if ($user->hasPermissionTo('sales-ticket-show')) {
            $incompleteSalesOrdersQuery = SalesOrder::query()
                ->whereNotIn('status', [SalesOrderStatusEnum::DELIVERED, SalesOrderStatusEnum::CANCELLED]);
            if (! $isSuperAdmin) {
                $incompleteSalesOrdersQuery->whereIn('branch_id', $userBranchIds);
            }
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

            if (! $isSuperAdmin) {
                $equipmentQuery->whereIn('tickets.assigned_branch_id', $userBranchIds);
            }

            $data['top_equipment'] = $equipmentQuery->get()->map(function ($item) {
                return [
                    'id' => $item->id,
                    'serial_number' => $item->serial_number,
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

            if (! $isSuperAdmin) {
                $branchesQuery->whereIn('branches.id', $userBranchIds);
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

            if (! $isSuperAdmin) {
                $engineersQuery->whereHas('branches', function ($q) use ($userBranchIds) {
                    $q->whereIn('branch_id', $userBranchIds);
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

        // Flow Chart: Top Actions/Treatments during Engineer Visits
        if ($user->hasPermissionTo('ticket-show')) {
            $actionsQuery = TicketReportForm::query()
                ->selectRaw('action, COUNT(*) as count')
                ->whereNotNull('action')
                ->where('action', '!=', '')
                ->groupBy('action')
                ->orderByDesc('count')
                ->limit(10);

            // Filter by user's branches through ticket visits
            if (! $isSuperAdmin) {
                $actionsQuery->whereHas('ticketVisit.ticket', function ($q) use ($userBranchIds) {
                    $q->whereIn('assigned_branch_id', $userBranchIds);
                });
            }

            $actionsFromField = $actionsQuery->get()->map(function ($item) {
                return [
                    'action' => $item->action,
                    'count' => (int) $item->count,
                ];
            });

            // Also get from actions_taken JSON field
            $actionsTakenQuery = TicketReportForm::query()
                ->whereNotNull('actions_taken');

            if (! $isSuperAdmin) {
                $actionsTakenQuery->whereHas('ticketVisit.ticket', function ($q) use ($userBranchIds) {
                    $q->whereIn('assigned_branch_id', $userBranchIds);
                });
            }

            $actionsFromJson = $actionsTakenQuery->get()
                ->flatMap(function ($form) {
                    $actions = $form->actions_taken ?? [];

                    return is_array($actions) ? $actions : [];
                })
                ->filter()
                ->countBy();

            // Merge results
            $mergedActions = [];
            foreach ($actionsFromField as $item) {
                $action = $item['action'];
                $mergedActions[$action] = ($mergedActions[$action] ?? 0) + $item['count'];
            }

            foreach ($actionsFromJson as $action => $count) {
                $mergedActions[$action] = ($mergedActions[$action] ?? 0) + $count;
            }

            // Sort and limit
            arsort($mergedActions);
            $data['top_actions'] = collect($mergedActions)
                ->take(10)
                ->map(function ($count, $action) {
                    return [
                        'action' => $action,
                        'count' => $count,
                    ];
                })
                ->values();
        }

        // Recent Maintenance Tickets (Last 10)
        if ($user->hasPermissionTo('ticket-show')) {
            $recentTicketsQuery = Ticket::query()
                ->with(['customer.employee', 'assignedBranch', 'assignedEngineer.employee'])
                ->orderByDesc('id')
                ->limit(10);

            if (! $isSuperAdmin) {
                $recentTicketsQuery->whereIn('assigned_branch_id', $userBranchIds);
            }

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
                ->with(['customer.employee'])
                ->orderByDesc('id')
                ->limit(10);

            if (! $isSuperAdmin) {
                $recentSalesTicketsQuery->whereIn('branch_id', $userBranchIds);
            }

            $data['recent_sales_tickets'] = $recentSalesTicketsQuery->get()->map(function ($order) {
                return [
                    'id' => $order->id,
                    'code' => $order->code,
                    'status' => $order->status->value,
                    'customer' => [
                        'id' => $order->customer?->id,
                        'name_ar' => $order->customer?->employee?->name,
                        'name_en' => $order->customer?->employee?->name,
                    ],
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
