<?php

namespace App\Services\V1\Delete;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserDeletionService
{
    public function canDelete(User $user): bool
    {
        // Check if user is referenced in any table (operations like creating/updating records, transfers, assignments, etc.)
        $hasReferences = DB::table('sales_orders')
            ->where('created_by_id', $user->id)
            ->orWhere('updated_by_id', $user->id)
            ->exists()
            || DB::table('ticket_transfers')
                ->where('transferred_by', $user->id)
                ->exists()
            || DB::table('branchables')
                ->where('assigned_by', $user->id)
                ->exists()
            || (Schema::hasTable('branch_customer') && Schema::hasColumn('branch_customer', 'assigned_by') && DB::table('branch_customer')
                ->where('assigned_by', $user->id)
                ->exists())
            || DB::table('ticket_actions')
                ->where('created_by', $user->id)
                ->exists()
            || (Schema::hasTable('pending_transfers') && DB::table('pending_transfers')
                ->where('requested_by_user_id', $user->id)
                ->orWhere('reviewed_by_user_id', $user->id)
                ->exists())
            || (Schema::hasTable('ticket_status_logs') && DB::table('ticket_status_logs')
                ->where('changed_by_user_id', $user->id)
                ->exists());

        return ! $hasReferences;
    }

    public function getDeletionErrors(User $user): array
    {
        $errors = [];

        // Check sales orders (creating/updating)
        if (DB::table('sales_orders')->where('created_by_id', $user->id)->orWhere('updated_by_id', $user->id)->exists()) {
            $errors[] = 'المستخدم مرتبط بطلبات مبيعات (إنشاء/تعديل)';
        }

        // Check ticket transfers
        if (DB::table('ticket_transfers')->where('transferred_by', $user->id)->exists()) {
            $errors[] = 'المستخدم قام بتحويل طلبات صيانة/مبيعات';
        }

        // Check branch assignments (إضافة مهندسين، موظفين للفروع)
        if (DB::table('branchables')->where('assigned_by', $user->id)->exists()) {
            $errors[] = 'المستخدم قام بإضافة/تعيين مهندسين، موظفين للفروع';
        }

        // Check customer assignments (إضافة عملاء للفروع)
        if (Schema::hasTable('branch_customer') && Schema::hasColumn('branch_customer', 'assigned_by')) {
            if (DB::table('branch_customer')->where('assigned_by', $user->id)->exists()) {
                $errors[] = 'المستخدم قام بإضافة عملاء للفروع';
            }
        }

        // Check ticket actions (reject/transfer)
        if (DB::table('ticket_actions')->where('created_by', $user->id)->exists()) {
            $errors[] = 'المستخدم قام بإجراءات على طلبات الصيانة (رفض/تحويل)';
        }

        // Check pending transfers
        if (Schema::hasTable('pending_transfers')) {
            if (DB::table('pending_transfers')->where('requested_by_user_id', $user->id)->exists()) {
                $errors[] = 'المستخدم قام بطلب تحويلات معلقة';
            }

            if (DB::table('pending_transfers')->where('reviewed_by_user_id', $user->id)->exists()) {
                $errors[] = 'المستخدم قام بمراجعة تحويلات معلقة';
            }
        }

        // Check ticket status logs
        if (Schema::hasTable('ticket_status_logs')) {
            if (DB::table('ticket_status_logs')->where('changed_by_user_id', $user->id)->exists()) {
                $errors[] = 'المستخدم قام بتغيير حالات طلبات الصيانة';
            }
        }

        return $errors;
    }

    public function delete(User $user): bool
    {
        $errors = $this->getDeletionErrors($user);
        if (! empty($errors)) {
            throw new \Exception(implode(' ', $errors));
        }

        return $user->delete();
    }
}
