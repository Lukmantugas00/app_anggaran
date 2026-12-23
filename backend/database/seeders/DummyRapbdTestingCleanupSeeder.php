<?php

namespace Database\Seeders;

use App\Models\BudgetEntry;
use App\Models\Notification;
use App\Models\User;
use App\Models\VerificationHistory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes ONLY what DummyRapbdTestingSeeder created: usulan whose catatan_operator starts with
 * "DUMMY_TEST-" (plus their rincian, verification history and notifications) and the inactive
 * dummy_test_* accounts. Nothing else is touched. Refuses to run in production.
 *
 * Run: php artisan db:seed --class=DummyRapbdTestingCleanupSeeder
 */
class DummyRapbdTestingCleanupSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DummyRapbdTestingCleanupSeeder tidak boleh dijalankan di production.');
        }

        DB::transaction(function () {
            $ids = BudgetEntry::withTrashed()->where('sumber_dana', 'DUMMY_TEST')->where('catatan_operator', 'like', 'DUMMY_TEST-%')->pluck('id');
            $users = User::where('username', 'like', 'dummy_test_%')->where('email', 'like', '%@dummy.test')->where('status', 'Nonaktif')->pluck('id');

            VerificationHistory::whereIn('budget_entry_id', $ids)->delete();
            Notification::whereIn('record_id', $ids->map(fn ($id) => (string) $id))->delete();
            // Rincian are removed by the cascade on budget_entry_details.budget_entry_id.
            $entries = BudgetEntry::withTrashed()->whereIn('id', $ids)->forceDelete();

            // Only delete dummy accounts that are no longer referenced by any other data.
            $deletableUsers = $users->filter(fn ($id) => ! BudgetEntry::withTrashed()->where(fn ($q) => $q->where('created_by', $id)->orWhere('verified_by', $id)->orWhere('review_started_by', $id))->exists()
                && ! VerificationHistory::where('verifier_id', $id)->exists());
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $deletableUsers)->delete();
            Notification::whereIn('user_id', $deletableUsers)->delete();
            $removedUsers = User::whereIn('id', $deletableUsers)->delete();

            $this->command?->info("DUMMY_TEST dibersihkan: {$entries} usulan, {$removedUsers} akun dummy.");
        });
    }
}
