<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kyc_submissions', function (Blueprint $table): void {
            $table->string('subject_role', 20)->default('customer')->after('user_id');
            $table->string('clearance_code', 32)->nullable()->after('subject_role');
            $table->index('subject_role', 'kyc_submissions_subject_role_index');
            $table->unique('clearance_code', 'kyc_submissions_clearance_code_unique');
        });

        $riderUserIds = DB::table('riders')
            ->pluck('user_id')
            ->merge(
                DB::table('users')
                    ->where('role', 'rider')
                    ->pluck('id'),
            )
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->all();

        $riderUserLookup = array_flip($riderUserIds);

        DB::table('kyc_submissions')
            ->select(['id', 'user_id'])
            ->orderBy('id')
            ->chunkById(200, function ($submissions) use ($riderUserLookup): void {
                foreach ($submissions as $submission) {
                    $subjectRole = isset($riderUserLookup[(int) $submission->user_id])
                        ? 'rider'
                        : 'customer';
                    $prefix = $subjectRole === 'rider' ? 'RID-KYC-' : 'CUS-KYC-';

                    DB::table('kyc_submissions')
                        ->where('id', $submission->id)
                        ->update([
                            'subject_role' => $subjectRole,
                            'clearance_code' => $prefix.str_pad((string) $submission->id, 4, '0', STR_PAD_LEFT),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('kyc_submissions', function (Blueprint $table): void {
            $table->dropUnique('kyc_submissions_clearance_code_unique');
            $table->dropIndex('kyc_submissions_subject_role_index');
            $table->dropColumn(['subject_role', 'clearance_code']);
        });
    }
};
