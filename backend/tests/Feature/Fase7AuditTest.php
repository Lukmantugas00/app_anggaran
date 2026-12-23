<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BudgetImportWorkbook;
use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\ImportHistory;
use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\Notification;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\SubmissionPeriod;
use App\Models\User;
use App\Models\VerificationHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * FASE 7 audit: authentication with real tokens, the role/permission matrix over the HTTP
 * API, IDOR, mass assignment, injection/XSS handling and the complete business flow.
 * Runs on the separate SQLite test database only.
 */
class Fase7AuditTest extends TestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'Uji#Fase7-2026';

    /** @var array<string, User> */
    protected array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        foreach (['ADMIN' => null, 'OPERATOR' => 1, 'VERIFIKATOR' => null, 'PIMPINAN' => null] as $role => $opd) {
            $this->users[$role] = $this->makeUser(strtolower($role).'7', $role, $opd);
        }
        $this->users['OPERATOR2'] = $this->makeUser('operator7b', 'OPERATOR', 2);
    }

    protected function makeUser(string $username, string $role, ?int $opdId, string $status = 'Aktif'): User
    {
        return User::create([
            'name' => "Uji {$username}", 'username' => $username, 'email' => "{$username}@uji.local",
            'nip' => '19800101'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT),
            'password' => Hash::make(self::PASSWORD), 'role_id' => $role, 'opd_id' => $opdId, 'status' => $status,
        ]);
    }

    /** Logs in through the real endpoint and returns the bearer token. */
    protected function login(string $key): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/login', ['identifier' => $this->users[$key]->username, 'password' => self::PASSWORD])
            ->assertOk()->json('token');
    }

    /**
     * Request with a bearer token; auth guards are reset so every call is authenticated afresh.
     *
     * @param  array<string, mixed>  $data
     */
    protected function api(string $token, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($method, $uri, $data);
    }

    protected function openPeriod(): void
    {
        SubmissionPeriod::query()->update(['status' => 'Ditutup']);
        SubmissionPeriod::create(['tahap' => 'Tahap Uji', 'mulai' => now('Asia/Jakarta')->subDay()->toDateString(), 'selesai' => now('Asia/Jakarta')->addMonth()->toDateString(), 'status' => 'Dibuka']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        $id = fn (string $model, string $kode) => (int) $model::where('kode', $kode)->value('id');

        return [
            'tahun' => '2026', 'opd_id' => 1,
            'prioritas_nasional_id' => 1, 'prioritas_provinsi_id' => 1, 'prioritas_kabupaten_id' => 1,
            'program_id' => $id(Program::class, '1.01.02'), 'kegiatan_id' => $id(Kegiatan::class, '1.01.02.2.01'),
            'subkegiatan_id' => $id(Subkegiatan::class, '1.01.02.2.01.0006'),
            'indikator_program_id' => $id(Indikator::class, '1.01.02.1'), 'indikator_kegiatan_id' => $id(Indikator::class, '1.01.02.2.01.1'),
            'indikator_subkegiatan_id' => $id(Indikator::class, '1.01.02.2.01.0006.1'),
            'kua_ppas_program' => 2_000_000_000, 'kua_ppas_kegiatan' => 800_000_000, 'kua_ppas_subkegiatan' => 300_000_000,
            'rapbd_program' => 2_100_000_000, 'rapbd_kegiatan' => 850_000_000,
            'catatan_operator' => 'Penyesuaian volume.',
            'details' => [
                ['uraian' => 'Rehabilitasi ruang kelas', 'volume' => '4', 'satuan' => 'Ruang', 'harga_satuan' => 75_000_000],
                ['uraian' => 'Pengawasan', 'volume' => '1.5', 'satuan' => 'Paket', 'harga_satuan' => 10_000_001],
            ],
            ...$overrides,
        ];
    }

    // ================================================================= B. AUTHENTICATION

    public function test_login_variants_and_generic_error_messages(): void
    {
        // Valid, case-insensitive username and email.
        $this->postJson('/api/v1/login', ['identifier' => 'OPERATOR7', 'password' => self::PASSWORD])->assertOk()->assertJsonStructure(['token', 'user', 'permissions']);
        $this->postJson('/api/v1/login', ['identifier' => 'operator7@UJI.local', 'password' => self::PASSWORD])->assertOk();

        // Wrong password and unknown identifier (e.g. an unregistered NIP) give the same message.
        $wrong = $this->postJson('/api/v1/login', ['identifier' => 'operator7', 'password' => 'salah'])->assertStatus(422)->json('errors.identifier.0');
        $unknown = $this->postJson('/api/v1/login', ['identifier' => '199901012020011999', 'password' => 'apa saja'])->assertStatus(422)->json('errors.identifier.0');
        $this->assertSame($wrong, $unknown);
        $this->assertStringNotContainsString('tidak ditemukan', $unknown);

        // Response never exposes the password hash.
        $user = $this->postJson('/api/v1/login', ['identifier' => 'admin7', 'password' => self::PASSWORD])->json('user');
        $this->assertArrayNotHasKey('password', $user);
        $this->assertArrayNotHasKey('remember_token', $user);
    }

    public function test_inactive_account_cannot_login_and_deactivation_revokes_tokens(): void
    {
        $this->makeUser('nonaktif7', 'OPERATOR', 1, 'Nonaktif');
        $this->postJson('/api/v1/login', ['identifier' => 'nonaktif7', 'password' => self::PASSWORD])
            ->assertStatus(422)->assertJsonPath('errors.identifier.0', 'Akun berstatus nonaktif. Hubungi Administrator sistem.');

        $operatorToken = $this->login('OPERATOR');
        $this->api($operatorToken, 'GET', '/api/v1/me')->assertOk();

        $admin = $this->login('ADMIN');
        $this->api($admin, 'PUT', '/api/v1/users/'.$this->users['OPERATOR']->id, ['status' => 'Nonaktif'])->assertOk();
        $this->api($operatorToken, 'GET', '/api/v1/me')->assertStatus(401);
    }

    public function test_logout_revokes_the_token_and_expired_tokens_are_rejected(): void
    {
        $token = $this->login('VERIFIKATOR');
        $this->api($token, 'POST', '/api/v1/logout')->assertOk();
        $this->api($token, 'GET', '/api/v1/me')->assertStatus(401);

        // Token past its own expiry.
        $expired = $this->users['PIMPINAN']->createToken('uji', ['*'], now()->subMinute())->plainTextToken;
        $this->api($expired, 'GET', '/api/v1/me')->assertStatus(401);

        // Token older than the configured lifetime (sanctum.expiration minutes).
        $fresh = $this->login('PIMPINAN');
        $this->api($fresh, 'GET', '/api/v1/me')->assertOk();
        $this->travel((int) config('sanctum.expiration') + 1)->minutes();
        $this->api($fresh, 'GET', '/api/v1/me')->assertStatus(401);
        $this->assertNotNull(config('sanctum.expiration'), 'Tokens must have a finite lifetime.');
    }

    public function test_protected_api_rejects_missing_or_invalid_tokens_with_json_401(): void
    {
        foreach (['/api/v1/me', '/api/v1/budget-entries', '/api/v1/users', '/api/v1/recap/opd?tahun=2026', '/api/v1/reports/export?type=status&tahun=2026&format=xlsx', '/api/v1/imports/template'] as $uri) {
            $this->getJson($uri)->assertStatus(401);
            // Without an Accept header (browser address bar, curl): still a JSON 401, never a 500.
            $this->get($uri)->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
            $this->app['auth']->forgetGuards();
            $this->withToken('1|tokenpalsu')->getJson($uri)->assertStatus(401);
        }
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', ['identifier' => 'admin7', 'password' => 'salah'])->assertStatus(422);
        }
        $this->postJson('/api/v1/login', ['identifier' => 'admin7', 'password' => 'salah'])->assertStatus(429);
    }

    // ================================================================= C. ROLE MATRIX

    public function test_role_permission_matrix_over_the_api(): void
    {
        $this->openPeriod();
        $entry = BudgetEntry::create([...collect($this->payload())->except('details')->all(), 'rapbd_subkegiatan' => 315_000_002, 'nomor_urut' => 1, 'status' => 'Diajukan', 'created_by' => $this->users['OPERATOR']->id]);

        // [method, uri, body, roles that are allowed]; allowed => not 401/403, others => 403.
        $matrix = [
            ['GET', '/api/v1/users', [], ['ADMIN']],
            ['POST', '/api/v1/users', [], ['ADMIN']],
            ['PUT', '/api/v1/settings', [], ['ADMIN']],
            ['GET', '/api/v1/roles', [], ['ADMIN']],
            ['POST', '/api/v1/master/opds', [], ['ADMIN']],
            ['PUT', '/api/v1/master/programs/1', [], ['ADMIN']],
            ['DELETE', '/api/v1/master/subkegiatans/999999', [], ['ADMIN']],
            ['POST', '/api/v1/master/submission-periods', [], ['ADMIN']],
            ['GET', '/api/v1/activity-logs', [], ['ADMIN', 'PIMPINAN']],
            ['POST', '/api/v1/budget-entries', [], ['OPERATOR']],
            ['PUT', "/api/v1/budget-entries/{$entry->id}", [], ['OPERATOR']],
            ['POST', "/api/v1/budget-entries/{$entry->id}/submit", [], ['OPERATOR']],
            ['DELETE', "/api/v1/budget-entries/{$entry->id}", [], ['OPERATOR']],
            ['GET', '/api/v1/imports/template', [], ['OPERATOR']],
            ['POST', '/api/v1/imports/preview', [], ['OPERATOR']],
            ['GET', '/api/v1/import-histories', [], ['ADMIN', 'OPERATOR']],
            ['POST', "/api/v1/budget-entries/{$entry->id}/start-review", [], ['VERIFIKATOR']],
            ['GET', "/api/v1/budget-entries/{$entry->id}/verification-check", [], ['VERIFIKATOR']],
            ['POST', "/api/v1/budget-entries/{$entry->id}/verify", [], ['VERIFIKATOR']],
            ['GET', '/api/v1/dashboard/summary?tahun=2026', [], ['ADMIN', 'OPERATOR', 'VERIFIKATOR', 'PIMPINAN']],
            ['GET', '/api/v1/budget-entries', [], ['ADMIN', 'OPERATOR', 'VERIFIKATOR', 'PIMPINAN']],
            ['GET', '/api/v1/recap/opd?tahun=2026', [], ['ADMIN', 'OPERATOR', 'VERIFIKATOR', 'PIMPINAN']],
            ['GET', '/api/v1/reports/preview?type=opd_semua&tahun=2026', [], ['ADMIN', 'OPERATOR', 'VERIFIKATOR', 'PIMPINAN']],
            ['GET', '/api/v1/master/opds', [], ['ADMIN', 'OPERATOR', 'VERIFIKATOR', 'PIMPINAN']],
        ];

        $tokens = collect(['ADMIN', 'OPERATOR', 'VERIFIKATOR', 'PIMPINAN'])->mapWithKeys(fn ($r) => [$r => $this->login($r)]);
        $failures = [];
        foreach ($matrix as [$method, $uri, $body, $allowed]) {
            foreach ($tokens as $role => $token) {
                $status = $this->api($token, $method, $uri, $body)->baseResponse->getStatusCode();
                $ok = in_array($role, $allowed, true) ? ! in_array($status, [401, 403], true) : $status === 403;
                if (! $ok) {
                    $failures[] = "{$role} {$method} {$uri} -> {$status}";
                }
            }
        }
        $this->assertSame([], $failures);

        // Pimpinan is read-only: nothing was written by any of the denied calls.
        $this->assertSame('Diajukan', $entry->fresh()->status);
    }

    // ================================================================= I. IDOR / MASS ASSIGNMENT / INJECTION

    public function test_operator_cannot_reach_other_opd_or_other_users_data(): void
    {
        $other = BudgetEntry::create([...collect($this->payload(['opd_id' => 2]))->except('details')->all(), 'rapbd_subkegiatan' => 1, 'nomor_urut' => 1, 'status' => 'Draft', 'created_by' => $this->users['OPERATOR2']->id]);
        $token = $this->login('OPERATOR');

        foreach (['GET' => "/api/v1/budget-entries/{$other->id}", 'GET2' => "/api/v1/budget-entries/{$other->id}/history", 'GET3' => "/api/v1/budget-entries/{$other->id}/submission-check", 'PUT' => "/api/v1/budget-entries/{$other->id}", 'DELETE' => "/api/v1/budget-entries/{$other->id}", 'POST' => "/api/v1/budget-entries/{$other->id}/submit"] as $method => $uri) {
            $verb = rtrim($method, '0123456789');
            $this->assertContains($this->api($token, $verb, $uri, $this->payload())->baseResponse->getStatusCode(), [403, 404], "{$method} {$uri}");
        }
        $this->assertSame('Draft', $other->fresh()->status);
        $this->assertNull(BudgetEntry::where('opd_id', 2)->where('created_by', $this->users['OPERATOR']->id)->first());
        $this->assertSame(0, (int) collect($this->api($token, 'GET', '/api/v1/budget-entries?opd_id=2')->json('data'))->where('opd_id', 2)->count());

        // Another user's notification and import.
        $note = Notification::create(['user_id' => $this->users['OPERATOR2']->id, 'title' => 'x', 'message' => 'x', 'timestamp' => now(), 'type' => 'info']);
        $this->api($token, 'GET', "/api/v1/notifications/{$note->id}")->assertStatus(404);
        $this->api($token, 'POST', "/api/v1/notifications/{$note->id}/mark-read")->assertStatus(404);
        $import = ImportHistory::create(['file_name' => 'x.xlsx', 'uploaded_by' => $this->users['OPERATOR2']->id, 'uploaded_at' => now(), 'total_rows' => 0, 'valid_rows' => 0, 'invalid_rows' => 0, 'status' => 'Pratinjau']);
        $this->api($token, 'GET', "/api/v1/import-histories/{$import->id}")->assertStatus(404);
        // Confirming someone else's import is refused (403: only the uploader may process it).
        $this->assertContains($this->api($token, 'POST', "/api/v1/imports/{$import->id}/confirm")->baseResponse->getStatusCode(), [403, 404]);
        $this->assertSame('Pratinjau', $import->fresh()->status);
    }

    public function test_mass_assignment_cannot_set_status_owner_or_totals(): void
    {
        $this->openPeriod();
        $token = $this->login('OPERATOR');

        $res = $this->api($token, 'POST', '/api/v1/budget-entries', $this->payload([
            'status' => 'Disetujui', 'created_by' => $this->users['ADMIN']->id, 'verified_by' => $this->users['VERIFIKATOR']->id,
            'rapbd_subkegiatan' => 1, 'nomor_urut' => 999, 'opd_id' => 2,
        ]));
        // SKPD 2 is outside the operator's assignment: refused, nothing stored.
        $this->assertContains($res->status(), [403, 422]);

        $id = $this->api($token, 'POST', '/api/v1/budget-entries', $this->payload(['status' => 'Disetujui', 'created_by' => $this->users['ADMIN']->id, 'rapbd_subkegiatan' => 1, 'nomor_urut' => 999]))
            ->assertCreated()->json('data.id');
        $entry = BudgetEntry::findOrFail($id);
        $this->assertSame('Draft', $entry->status);
        $this->assertSame($this->users['OPERATOR']->id, (int) $entry->created_by);
        $this->assertNull($entry->verified_by);
        // 4 x 75.000.000 + 1,5 x 10.000.001 = 300.000.000 + 15.000.001,5 -> 315.000.002 (half-up).
        $this->assertSame(315_000_002, (int) $entry->rapbd_subkegiatan);
        $this->assertNotSame(999, (int) $entry->nomor_urut);

        // Non-admin cannot escalate through the users endpoint.
        $this->api($token, 'PUT', '/api/v1/users/'.$this->users['OPERATOR']->id, ['role_id' => 'ADMIN'])->assertStatus(403);
        $this->assertSame('OPERATOR', $this->users['OPERATOR']->fresh()->role_id);
    }

    public function test_injection_and_markup_are_treated_as_plain_data(): void
    {
        $token = $this->login('ADMIN');
        foreach (["' OR 1=1 --", '"; DROP TABLE users; --', '%_\\'] as $needle) {
            $q = urlencode($needle);
            $this->api($token, 'GET', "/api/v1/budget-entries?search={$q}")->assertOk()->assertJsonPath('total', 0);
            $this->api($token, 'GET', "/api/v1/recap/opd?tahun=2026&search={$q}")->assertOk()->assertJsonPath('total', 0);
            $this->api($token, 'GET', "/api/v1/import-histories?search={$q}")->assertOk();
            $this->api($token, 'GET', "/api/v1/activity-logs?search={$q}")->assertOk();
        }
        $this->assertGreaterThan(0, User::count());
        // Sort/direction cannot inject SQL either.
        $this->api($token, 'GET', '/api/v1/recap/opd?tahun=2026&sort=nama;drop&direction=desc')->assertStatus(422);

        // Markup in data is escaped in the PDF template (Blade {{ }}).
        $html = view('reports.pdf', [
            'report' => ['title' => 'Uji', 'subtitle' => '', 'columns' => [['key' => 'nama', 'label' => 'Nama', 'type' => 'text']], 'totals' => [], 'totals_label' => 'TOTAL', 'filters' => ['X' => '<b>y</b>'], 'status_summary' => [], 'notes' => []],
            'rows' => [['nama' => '<script>alert(1)</script>']], 'identity' => ['instansi' => 'I', 'aplikasi' => 'A', 'subjudul' => ''], 'userName' => '<img src=x>', 'generatedAt' => now(), 'orientation' => 'landscape',
        ])->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
    }

    // ================================================================= K. PERFORMANCE (N+1)

    public function test_list_and_recap_endpoints_do_not_grow_queries_with_data(): void
    {
        $make = function (int $from, int $count): void {
            for ($i = $from; $i < $from + $count; $i++) {
                $entry = BudgetEntry::create([...collect($this->payload(['opd_id' => 1 + ($i % 2)]))->except('details')->all(), 'subkegiatan_id' => 1 + ($i % 8), 'rapbd_subkegiatan' => 1000, 'nomor_urut' => $i + 1, 'status' => ['Draft', 'Diajukan', 'Disetujui'][$i % 3], 'created_by' => $this->users['OPERATOR']->id]);
                $entry->details()->create(['urutan' => 1, 'uraian' => 'x', 'volume' => 1, 'satuan' => 'u', 'harga_satuan' => 1000, 'jumlah' => 1000]);
            }
        };
        $endpoints = [
            '/api/v1/budget-entries?per_page=100',
            '/api/v1/dashboard/summary?tahun=2026',
            '/api/v1/recap/opd?tahun=2026&status=semua',
            '/api/v1/recap/hierarki?tahun=2026&status=semua',
            '/api/v1/reports/preview?type=status&tahun=2026&per_page=200',
            '/api/v1/reports/preview?type=rincian&tahun=2026&per_page=200',
            '/api/v1/reports/preview?type=perbandingan&tingkat=usulan&tahun=2026&status=semua&per_page=200',
        ];
        $token = $this->login('ADMIN');
        $count = function (string $uri) use ($token): int {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $this->api($token, 'GET', $uri)->assertOk();
            $n = count(\DB::getQueryLog());
            \DB::disableQueryLog();

            return $n;
        };

        $make(0, 3);
        $small = array_map($count, $endpoints);
        $make(3, 45);
        $large = array_map($count, $endpoints);

        // 3 -> 48 entries: the number of queries must not increase (no N+1). It may drop by one
        // when an eager-loaded relation happens to be empty for the smaller set.
        foreach ($endpoints as $i => $uri) {
            $this->assertLessThanOrEqual($small[$i], $large[$i], "N+1 on {$uri}: {$small[$i]} -> {$large[$i]} queries");
            $this->assertLessThanOrEqual(20, $large[$i], "Too many queries on {$uri}");
        }
    }

    public function test_volume_recap_and_export_stay_correct_and_fast(): void
    {
        // 1.000 entries + 1.000 rincian inserted in bulk (test database only).
        $base = collect($this->payload())->except('details')->all();
        $now = now();
        $rows = [];
        for ($i = 0; $i < 1000; $i++) {
            $rows[] = [...$base, 'opd_id' => 1 + ($i % 2), 'subkegiatan_id' => 1 + ($i % 8), 'kua_ppas_subkegiatan' => 1000 + $i, 'rapbd_subkegiatan' => 2000 + $i, 'nomor_urut' => $i + 1, 'status' => ['Draft', 'Diajukan', 'Dikembalikan', 'Disetujui'][$i % 4], 'created_by' => $this->users['OPERATOR']->id, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            \DB::table('budget_entries')->insert($chunk);
        }
        $ids = \DB::table('budget_entries')->pluck('id');
        foreach ($ids->chunk(200) as $chunk) {
            \DB::table('budget_entry_details')->insert($chunk->map(fn ($id) => ['budget_entry_id' => $id, 'urutan' => 1, 'uraian' => 'x', 'volume' => 1, 'satuan' => 'u', 'harga_satuan' => 1, 'jumlah' => 1, 'created_at' => $now, 'updated_at' => $now])->all());
        }
        // Expected: Disetujui = every 4th entry (i % 4 == 3).
        $expected = collect(range(0, 999))->filter(fn ($i) => $i % 4 === 3)->sum(fn ($i) => 2000 + $i);

        $token = $this->login('PIMPINAN');
        $timed = function (string $uri) use ($token): array {
            $t = microtime(true);
            $res = $this->api($token, 'GET', $uri)->assertOk();

            return [$res, microtime(true) - $t];
        };

        [$opd, $t1] = $timed('/api/v1/recap/opd?tahun=2026');
        $this->assertSame($expected, $opd->json('totals.rapbd_perubahan'));
        [$dash, $t2] = $timed('/api/v1/dashboard/summary?tahun=2026');
        $this->assertSame($expected, $dash->json('data.nominal.rapbd_subkegiatan'));
        [$pn, $t3] = $timed('/api/v1/reports/preview?type=prioritas&tingkat=nasional&tahun=2026&status=semua');
        $this->assertSame(collect(range(0, 999))->sum(fn ($i) => 2000 + $i), (int) collect($pn->json('data'))->sum('rapbd_perubahan'));
        [, $t4] = $timed('/api/v1/recap/hierarki?tahun=2026&status=semua');
        [$rin, $t5] = $timed('/api/v1/reports/preview?type=rincian&tahun=2026&status=semua&per_page=200');
        $this->assertSame(1000, $rin->json('total'));

        $t = microtime(true);
        $this->app['auth']->forgetGuards();
        $xlsx = $this->withToken($token)->get('/api/v1/reports/export?type=status&tahun=2026&status=semua&format=xlsx')->assertOk();
        $t6 = microtime(true) - $t;
        $this->assertGreaterThan(10_000, strlen($xlsx->streamedContent()));

        foreach (['recap/opd' => $t1, 'dashboard' => $t2, 'prioritas' => $t3, 'hierarki' => $t4, 'rincian' => $t5, 'excel 1000 baris' => $t6] as $label => $seconds) {
            $this->assertLessThan(5.0, $seconds, "{$label} took {$seconds}s for 1.000 entries");
        }
        fwrite(STDERR, sprintf("\n[volume 1000] opd %.2fs dash %.2fs pn %.2fs hier %.2fs rincian %.2fs xlsx %.2fs\n", $t1, $t2, $t3, $t4, $t5, $t6));
    }

    public function test_import_preview_of_the_maximum_2000_rows(): void
    {
        $headers = array_keys(BudgetImportWorkbook::COLUMNS);
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle(BudgetImportWorkbook::SHEET);
        $ws->fromArray([$headers], null, 'A1');
        $usulan = ['No_Usulan' => '1', 'Tahun' => '2026', 'Kode_SKPD' => 'DISDIK', 'Kode_PN' => 'PN-01', 'Kode_PP' => 'PP-01', 'Kode_PK' => 'PK-01', 'Kode_Program' => '1.01.02', 'Kode_Kegiatan' => '1.01.02.2.01', 'Kode_Subkegiatan' => '1.01.02.2.01.0006', 'KUA_Program' => 2000000000, 'KUA_Kegiatan' => 800000000, 'KUA_Subkegiatan' => 300000000, 'Perubahan_Program' => 2100000000, 'Perubahan_Kegiatan' => 850000000];
        $data = [];
        for ($r = 0; $r < 2000; $r++) {
            $no = (string) (intdiv($r, 200) + 1);
            $row = array_fill_keys($headers, null);
            $row = [...$row, 'No_Usulan' => $no, 'Uraian' => "Rincian {$r}", 'Volume' => 2, 'Satuan' => 'Unit', 'Harga_Satuan' => 1000 + $r];
            if ($r % 200 === 0) {
                $row = [...$row, ...$usulan, 'No_Usulan' => $no];
            }
            $data[] = array_map(fn ($h) => $row[$h], $headers);
        }
        $ws->fromArray($data, null, 'A2', true);
        $path = tempnam(sys_get_temp_dir(), 'big').'.xlsx';
        (new Xlsx($book))->save($path);
        $file = new UploadedFile($path, 'besar.xlsx', null, null, true);

        $this->openPeriod();
        Sanctum::actingAs($this->users['OPERATOR']);
        $t = microtime(true);
        $res = $this->post('/api/v1/imports/preview', ['file' => $file], ['Accept' => 'application/json'])->assertCreated();
        $seconds = microtime(true) - $t;
        fwrite(STDERR, sprintf("\n[import 2000 rows] preview %.2fs\n", $seconds));

        // 10 usulan x 200 rincian; all share one Subkegiatan, so usulan 2-10 are duplicates in the file.
        $res->assertJsonPath('data.summary.total_rows', 2000)
            ->assertJsonPath('data.summary.total_usulan', 10)
            ->assertJsonPath('data.summary.valid_usulan', 1)
            ->assertJsonPath('data.can_import', false);
        $this->assertSame(0, BudgetEntry::count(), 'Preview must not store budget data.');
        $this->assertLessThan(60.0, $seconds);
    }

    // ================================================================= PERIODE PENGISIAN

    public function test_admin_can_add_a_submission_period_and_others_cannot(): void
    {
        $admin = $this->login('ADMIN');
        $payload = ['tahap' => 'Tahap IV', 'mulai' => '2026-12-20', 'selesai' => '2027-01-10', 'status' => 'Akan Datang', 'keterangan' => null];

        $this->api($admin, 'POST', '/api/v1/master/submission-periods', $payload)->assertCreated()->assertJsonPath('data.tahap', 'Tahap IV');
        $this->assertContains('Tahap IV', array_column($this->api($admin, 'GET', '/api/v1/master/submission-periods?per_page=100')->json('data'), 'tahap'));

        // End before start and an unknown status are rejected by the server too.
        $this->api($admin, 'POST', '/api/v1/master/submission-periods', [...$payload, 'selesai' => '2026-12-01'])->assertStatus(422)->assertJsonValidationErrors('selesai');
        $this->api($admin, 'POST', '/api/v1/master/submission-periods', [...$payload, 'status' => 'Aneh'])->assertStatus(422)->assertJsonValidationErrors('status');

        foreach (['OPERATOR', 'VERIFIKATOR', 'PIMPINAN'] as $role) {
            $this->api($this->login($role), 'POST', '/api/v1/master/submission-periods', $payload)->assertStatus(403);
        }
    }

    public function test_period_search_does_not_bypass_the_status_filter(): void
    {
        // Audit A-2: "search" used an ungrouped orWhere, so status was ignored for tahap matches.
        SubmissionPeriod::query()->delete();
        foreach ([['Tahap I', 'Ditutup'], ['Tahap II', 'Dibuka'], ['Tahap III', 'Akan Datang']] as [$tahap, $status]) {
            SubmissionPeriod::create(['tahap' => $tahap, 'mulai' => '2026-01-01', 'selesai' => '2026-12-31', 'status' => $status, 'keterangan' => 'Pengajuan']);
        }
        $admin = $this->login('ADMIN');

        $this->assertSame(['Tahap I'], array_column($this->api($admin, 'GET', '/api/v1/master/submission-periods?search=Tahap&status=Ditutup')->assertOk()->json('data'), 'tahap'));
        $this->assertSame(['Tahap II'], array_column($this->api($admin, 'GET', '/api/v1/master/submission-periods?search=Pengajuan&status=Dibuka')->json('data'), 'tahap'));
        $this->api($admin, 'GET', '/api/v1/master/submission-periods?search=%25')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_adding_and_changing_periods_is_logged(): void
    {
        // Audit A-3: create and update were not in the activity log.
        $admin = $this->login('ADMIN');
        $id = $this->api($admin, 'POST', '/api/v1/master/submission-periods', ['tahap' => 'Tahap IV', 'mulai' => '2026-12-20', 'selesai' => '2027-01-10', 'status' => 'Akan Datang'])->assertCreated()->json('data.id');

        $created = ActivityLog::where('action', 'Tambah Periode Pengisian')->where('record_id', (string) $id)->firstOrFail();
        $this->assertSame('2026-12-20', $created->new_values['mulai']);

        $this->api($admin, 'PUT', "/api/v1/master/submission-periods/{$id}", ['selesai' => '2027-01-31'])->assertOk();
        $changed = ActivityLog::where('action', 'Ubah Periode Pengisian')->where('record_id', (string) $id)->firstOrFail();
        $this->assertSame(['selesai' => '2027-01-10'], $changed->old_values);
        $this->assertSame(['selesai' => '2027-01-31'], $changed->new_values);

        $this->api($admin, 'PUT', "/api/v1/master/submission-periods/{$id}", ['status' => 'Dibuka'])->assertOk();
        $this->assertTrue(ActivityLog::where('action', 'Buka Periode Pengisian')->where('record_id', (string) $id)->exists());

        // Saving without a real change writes no log entry.
        $before = ActivityLog::where('record_id', (string) $id)->count();
        $this->api($admin, 'PUT', "/api/v1/master/submission-periods/{$id}", ['status' => 'Dibuka'])->assertOk();
        $this->assertSame($before, ActivityLog::where('record_id', (string) $id)->count());
    }

    public function test_admin_deletes_only_closed_periods_and_the_deletion_is_logged(): void
    {
        $open = SubmissionPeriod::create(['tahap' => 'Tahap Buka', 'mulai' => '2026-12-01', 'selesai' => '2026-12-31', 'status' => 'Dibuka']);
        $closed = SubmissionPeriod::create(['tahap' => 'Tahap Lama', 'mulai' => '2026-01-01', 'selesai' => '2026-03-31', 'status' => 'Ditutup']);

        foreach (['OPERATOR', 'VERIFIKATOR', 'PIMPINAN'] as $role) {
            $this->api($this->login($role), 'DELETE', "/api/v1/master/submission-periods/{$closed->id}")->assertStatus(403);
        }

        $admin = $this->login('ADMIN');
        // An open period must be closed first.
        $this->api($admin, 'DELETE', "/api/v1/master/submission-periods/{$open->id}")->assertStatus(422);
        $this->assertNotNull($open->fresh());

        $this->api($admin, 'DELETE', "/api/v1/master/submission-periods/{$closed->id}")->assertOk();
        $this->assertNull(SubmissionPeriod::find($closed->id));
        $log = ActivityLog::where('action', 'Hapus Periode Pengisian')->latest('id')->firstOrFail();
        $this->assertSame('Tahap Lama', $log->record_label);
        $this->assertSame('2026-01-01', $log->old_values['mulai']);

        $this->api($admin, 'DELETE', "/api/v1/master/submission-periods/{$closed->id}")->assertStatus(404);
    }

    // ================================================================= D. BUSINESS FLOW

    public function test_complete_business_flow_from_master_data_to_recap(): void
    {
        $this->openPeriod();
        $admin = $this->login('ADMIN');

        // 1-2. Admin manages master data and creates an operator account.
        $program = Program::where('kode', '1.01.02')->firstOrFail();
        $this->api($admin, 'PUT', "/api/v1/master/programs/{$program->id}", [...$program->only(['kode', 'nama', 'urusan', 'opd_id', 'tahun', 'status']), 'nama' => 'Program Pengelolaan Pendidikan'])->assertOk();
        $this->api($admin, 'POST', '/api/v1/users', ['name' => 'Operator Baru', 'username' => 'opbaru', 'email' => 'opbaru@uji.local', 'password' => self::PASSWORD, 'role_id' => 'OPERATOR', 'opd_id' => 1, 'status' => 'Aktif'])->assertCreated();
        $this->users['NEW'] = User::where('username', 'opbaru')->firstOrFail();

        // 3-6. Operator logs in, saves a draft and submits it.
        $op = $this->login('NEW');
        $id = $this->api($op, 'POST', '/api/v1/budget-entries', $this->payload())->assertCreated()->json('data.id');
        $this->api($op, 'GET', "/api/v1/budget-entries/{$id}/submission-check")->assertOk();
        $this->api($op, 'POST', "/api/v1/budget-entries/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'Diajukan');
        $this->api($op, 'POST', "/api/v1/budget-entries/{$id}/submit")->assertStatus(409); // no double submission
        $this->api($op, 'PUT', "/api/v1/budget-entries/{$id}", $this->payload())->assertStatus(422); // locked while submitted

        // 7-9. Verifier receives, reviews and returns it with a reason.
        $ver = $this->login('VERIFIKATOR');
        $this->assertContains($id, array_column($this->api($ver, 'GET', '/api/v1/budget-entries?status=Diajukan')->json('data'), 'id'));
        $this->api($ver, 'POST', "/api/v1/budget-entries/{$id}/start-review")->assertOk();
        $this->api($ver, 'POST', "/api/v1/budget-entries/{$id}/verify", ['decision' => 'Dikembalikan'])->assertStatus(422);
        $this->api($ver, 'POST', "/api/v1/budget-entries/{$id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'Lengkapi rincian pengawasan.'])->assertOk();

        // 10-11. Operator fixes and resubmits; verifier approves.
        $this->api($op, 'PUT', "/api/v1/budget-entries/{$id}", $this->payload(['catatan_operator' => 'Rincian dilengkapi.']))->assertOk();
        $this->api($op, 'POST', "/api/v1/budget-entries/{$id}/submit")->assertOk();
        $this->api($ver, 'POST', "/api/v1/budget-entries/{$id}/verify", ['decision' => 'Disetujui'])->assertOk()->assertJsonPath('data.status', 'Disetujui');
        $this->api($ver, 'POST', "/api/v1/budget-entries/{$id}/verify", ['decision' => 'Disetujui'])->assertStatus(409);
        $this->api($op, 'PUT', "/api/v1/budget-entries/{$id}", $this->payload())->assertStatus(422); // approved is locked

        // 12-13. The approved entry is in the recap; Pimpinan reads it but cannot change it.
        $pim = $this->login('PIMPINAN');
        $this->api($pim, 'GET', '/api/v1/recap/opd?tahun=2026&opd_id=1')->assertOk()->assertJsonPath('totals.rapbd_perubahan', 315_000_002);
        $this->api($pim, 'GET', '/api/v1/dashboard/summary?tahun=2026')->assertOk()->assertJsonPath('data.nominal.rapbd_subkegiatan', 315_000_002);
        $this->api($pim, 'POST', "/api/v1/budget-entries/{$id}/verify", ['decision' => 'Dikembalikan', 'notes' => 'coba ubah'])->assertStatus(403);
        $this->api($pim, 'PUT', "/api/v1/budget-entries/{$id}", $this->payload())->assertStatus(403);

        // Every step is traceable.
        $actions = ActivityLog::where('record_id', (string) $id)->where('module', 'Pengelolaan Data')->orderBy('id')->pluck('action')->all();
        foreach (['Buat Data Anggaran', 'Ajukan Pengajuan', 'Mulai Pemeriksaan', 'Ubah Data Anggaran'] as $expected) {
            $this->assertContains($expected, $actions, 'Riwayat: '.implode(', ', $actions));
        }
        $this->assertSame(['Dikembalikan', 'Disetujui'], VerificationHistory::where('budget_entry_id', $id)->orderBy('id')->pluck('decision')->all());
        $this->assertGreaterThanOrEqual(3, Notification::where('record_id', (string) $id)->where('user_id', $this->users['NEW']->id)->count());
    }
}
