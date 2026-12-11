<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Models\Maintenancegroupmaster;
use App\Models\Maintenanceheadmaster;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MaintenanceHeadAndGroupDeleteVisibilityTest extends TestCase
{
    protected array $createdGroupIds = [];
    protected array $createdHeadIds = [];
    protected array $createdBusMaintenanceIds = [];
    protected array $createdInvoiceFiles = [];
    protected $originalSelectedYearCookie = null;
    protected bool $hadSelectedYearCookie = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(CheckMenuPermission::class);
        $this->hadSelectedYearCookie = array_key_exists('selectedYear', $_COOKIE);
        $this->originalSelectedYearCookie = $_COOKIE['selectedYear'] ?? null;
        $_COOKIE['selectedYear'] = config('database.connections.dynamic.database');
    }

    protected function tearDown(): void
    {
        if ($this->hadSelectedYearCookie) {
            $_COOKIE['selectedYear'] = $this->originalSelectedYearCookie;
        } else {
            unset($_COOKIE['selectedYear']);
        }

        if (!empty($this->createdBusMaintenanceIds)) {
            DB::connection('dynamic')->table('bus_maintenance')->whereIn('id', $this->createdBusMaintenanceIds)->delete();
        }
        foreach ($this->createdInvoiceFiles as $filePath) {
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }
        if (!empty($this->createdHeadIds)) {
            DB::table('maintenanceheadmaster')->whereIn('id', $this->createdHeadIds)->delete();
        }
        if (!empty($this->createdGroupIds)) {
            DB::table('maintenancegroupmaster')->whereIn('id', $this->createdGroupIds)->delete();
        }

        parent::tearDown();
    }

    private function actingAsAdmin()
    {
        $user = new class extends User {
            public function hasRole($roles, string $guard = null): bool
            {
                return true;
            }

            public function hasAnyRole(...$roles): bool
            {
                return true;
            }
        };
        $user->id = 999998;
        $user->name = 'Test Admin';
        $user->role = 'Admin';
        $user->employee_id = 999998;

        return $this->actingAs($user);
    }

    public function test_deleted_maintenance_groups_and_heads_do_not_display_on_master_or_edit_pages(): void
    {
        $suffix = (string) random_int(10000, 99999);
        $activeGroupName = "Active Group {$suffix}";
        $deletedGroupName = "Deleted Group {$suffix}";
        $activeHeadName = "Active Head {$suffix}";
        $deletedHeadName = "Deleted Head {$suffix}";

        $activeGroup = Maintenancegroupmaster::create(['maintenance_group_name' => $activeGroupName]);
        $deletedGroup = Maintenancegroupmaster::create(['maintenance_group_name' => $deletedGroupName]);
        $this->createdGroupIds = [$activeGroup->id, $deletedGroup->id];

        $activeHead = Maintenanceheadmaster::create([
            'maintenance_group_name' => $activeGroupName,
            'maintenance_head_name' => $activeHeadName,
        ]);
        $deletedHead = Maintenanceheadmaster::create([
            'maintenance_group_name' => $deletedGroupName,
            'maintenance_head_name' => $deletedHeadName,
        ]);
        $this->createdHeadIds = [$activeHead->id, $deletedHead->id];

        $admin = $this->actingAsAdmin();

        // Delete the head via deleteh-maintenance-head-master
        $admin->get('/deleteh-maintenance-head-master/maintenanceheadmaster-' . $deletedHead->id)
            ->assertRedirect();

        // Delete the group via deleteg-maintenance-group-master
        $admin->get('/deleteg-maintenance-group-master/maintenancegroupmaster-' . $deletedGroup->id)
            ->assertRedirect();

        $this->assertDatabaseHas('maintenanceheadmaster', ['id' => $deletedHead->id, 'is_delete' => 1]);
        $this->assertDatabaseHas('maintenancegroupmaster', ['id' => $deletedGroup->id, 'is_delete' => 1]);

        // 1. Main page (/maintenance-head-master): dropdown & both tables must exclude deleted items
        $admin->get('/maintenance-head-master')
            ->assertOk()
            ->assertSee($activeGroupName)
            ->assertSee($activeHeadName)
            ->assertDontSee($deletedGroupName)
            ->assertDontSee($deletedHeadName)
            ->assertSee('deleteh-maintenance-head-master/maintenanceheadmaster-' . $activeHead->id);

        // 2. Edit head page (/view-maintenance-head-master/{id}): must exclude deleted items
        $admin->get('/view-maintenance-head-master/' . $activeHead->id)
            ->assertOk()
            ->assertSee($activeGroupName)
            ->assertSee($activeHeadName)
            ->assertDontSee($deletedGroupName)
            ->assertDontSee($deletedHeadName);

        // 3. Edit group page (/editg-maintenance-group-master/{id}): must exclude deleted items
        $admin->get('/editg-maintenance-group-master/' . $activeGroup->id)
            ->assertOk()
            ->assertSee($activeGroupName)
            ->assertSee($activeHeadName)
            ->assertDontSee($deletedGroupName)
            ->assertDontSee($deletedHeadName);
    }

    public function test_bus_maintenance_entry_saves_and_displays_selected_invoice_date(): void
    {
        $suffix = (string) random_int(10000, 99999);
        $group = Maintenancegroupmaster::create(['maintenance_group_name' => "Bus Group {$suffix}"]);
        $head = Maintenanceheadmaster::create([
            'maintenance_group_name' => "Bus Group {$suffix}",
            'maintenance_head_name' => "Bus Head {$suffix}",
        ]);
        $this->createdGroupIds[] = $group->id;
        $this->createdHeadIds[] = $head->id;

        $admin = $this->actingAsAdmin();
        $chosenDate = '2026-08-15';

        $admin->post('/store-bus-maintenance', [
            'vehicle_no' => 'TEST-BUS-' . $suffix,
            'maintenance_group_id' => $group->id,
            'maintenance_head_id' => $head->id,
            'invoice_date' => $chosenDate,
            'amount' => 2450,
            'remarks' => 'Date check entry',
        ])->assertRedirect();

        $saved = DB::connection('dynamic')->table('bus_maintenance')
            ->where('vehicle_no', 'TEST-BUS-' . $suffix)
            ->first();

        $this->assertNotNull($saved);
        $this->createdBusMaintenanceIds[] = $saved->id;
        $this->assertSame($chosenDate, $saved->invoice_date);
        $this->assertSame($chosenDate, $saved->maintenance_date);

        $admin->get('/bus-maintenance-entry')
            ->assertOk()
            ->assertSee('TEST-BUS-' . $suffix)
            ->assertSee('15-08-2026')
            ->assertSee('data-order="2026-08-15"', false);
    }

    public function test_long_invoice_filename_is_not_truncated_and_truncated_prefix_resolves(): void
    {
        $suffix = (string) random_int(10000, 99999);
        $group = Maintenancegroupmaster::create(['maintenance_group_name' => "Inv Group {$suffix}"]);
        $head = Maintenanceheadmaster::create([
            'maintenance_group_name' => "Inv Group {$suffix}",
            'maintenance_head_name' => "Inv Head {$suffix}",
        ]);
        $this->createdGroupIds[] = $group->id;
        $this->createdHeadIds[] = $head->id;

        $admin = $this->actingAsAdmin();
        $longUpload = UploadedFile::fake()->create(
            'Very-Long-Invoice-Filename-Exceeding-Fifty-Characters-' . $suffix . '.png',
            10,
            'image/png'
        );

        $admin->post('/store-bus-maintenance', [
            'vehicle_no' => 'TEST-INV-' . $suffix,
            'maintenance_group_id' => $group->id,
            'maintenance_head_id' => $head->id,
            'invoice_date' => '2026-09-20',
            'amount' => 1200,
            'invoice_file' => $longUpload,
        ])->assertRedirect();

        $saved = DB::connection('dynamic')->table('bus_maintenance')
            ->where('vehicle_no', 'TEST-INV-' . $suffix)
            ->first();

        $this->assertNotNull($saved);
        $this->createdBusMaintenanceIds[] = $saved->id;
        $this->assertLessThanOrEqual(50, strlen($saved->invoice_file));
        $this->assertStringEndsWith('.png', $saved->invoice_file);

        $diskPath = public_path('uploads/invoices/' . $saved->invoice_file);
        $this->createdInvoiceFiles[] = $diskPath;
        $this->assertFileExists($diskPath);

        // Also test prefix recovery for an existing truncated DB entry (...Asset.pn -> ...Asset.png)
        $legacyFilename = '9999999999_Legacy-Long-Filename-Asset-' . $suffix . '.png';
        $legacyTruncated = substr($legacyFilename, 0, 50);
        $legacyDiskPath = public_path('uploads/invoices/' . $legacyFilename);
        file_put_contents($legacyDiskPath, 'png-bytes');
        $this->createdInvoiceFiles[] = $legacyDiskPath;

        $legacyId = DB::connection('dynamic')->table('bus_maintenance')->insertGetId([
            'vehicle_no' => 'TEST-LEG-' . $suffix,
            'maintenance_group_id' => $group->id,
            'maintenance_head_id' => $head->id,
            'invoice_date' => '2026-09-21',
            'maintenance_date' => '2026-09-21',
            'amount' => 900,
            'invoice_file' => $legacyTruncated,
            'created_at' => now(),
        ]);
        $this->createdBusMaintenanceIds[] = $legacyId;

        $admin->get('/bus-maintenance-entry')
            ->assertOk()
            ->assertSee('uploads/invoices/' . $saved->invoice_file)
            ->assertSee('uploads/invoices/' . $legacyFilename);
    }

    public function test_bus_maintenance_history_supports_server_side_pagination_and_search(): void
    {
        $suffix = (string) random_int(10000, 99999);
        $group = Maintenancegroupmaster::create(['maintenance_group_name' => "Pag Group {$suffix}"]);
        $head = Maintenanceheadmaster::create([
            'maintenance_group_name' => "Pag Group {$suffix}",
            'maintenance_head_name' => "Pag Head {$suffix}",
        ]);
        $this->createdGroupIds[] = $group->id;
        $this->createdHeadIds[] = $head->id;

        for ($i = 1; $i <= 12; $i++) {
            $id = DB::connection('dynamic')->table('bus_maintenance')->insertGetId([
                'vehicle_no' => sprintf('PAG-%s-%02d', $suffix, $i),
                'maintenance_group_id' => $group->id,
                'maintenance_head_id' => $head->id,
                'invoice_date' => '2026-10-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'maintenance_date' => '2026-10-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'amount' => 100 + $i,
                'created_at' => now(),
            ]);
            $this->createdBusMaintenanceIds[] = $id;
        }

        $admin = $this->actingAsAdmin();

        // Page 1 with per_page=10 shows newest 10 (12 down to 03) and pagination links
        $admin->get('/bus-maintenance-entry?per_page=10')
            ->assertOk()
            ->assertSee("PAG-{$suffix}-12")
            ->assertSee("PAG-{$suffix}-03")
            ->assertDontSee("PAG-{$suffix}-01")
            ->assertSee('page=2');

        // Page 2 shows older entry 01
        $admin->get('/bus-maintenance-entry?per_page=10&page=2')
            ->assertOk()
            ->assertSee("PAG-{$suffix}-01");

        // Server-side search finds matching row across all pages
        $admin->get("/bus-maintenance-entry?per_page=10&search=PAG-{$suffix}-01")
            ->assertOk()
            ->assertSee("PAG-{$suffix}-01")
            ->assertDontSee("PAG-{$suffix}-12");
    }

    public function test_bus_maintenance_entry_can_be_edited_and_updated_preserving_existing_invoice(): void
    {
        $suffix = (string) random_int(10000, 99999);
        $group1 = Maintenancegroupmaster::create(['maintenance_group_name' => "Edit Group A {$suffix}"]);
        $group2 = Maintenancegroupmaster::create(['maintenance_group_name' => "Edit Group B {$suffix}"]);
        $head1 = Maintenanceheadmaster::create([
            'maintenance_group_name' => "Edit Group A {$suffix}",
            'maintenance_head_name' => "Edit Head A {$suffix}",
        ]);
        $head2 = Maintenanceheadmaster::create([
            'maintenance_group_name' => "Edit Group B {$suffix}",
            'maintenance_head_name' => "Edit Head B {$suffix}",
        ]);
        $this->createdGroupIds[] = $group1->id;
        $this->createdGroupIds[] = $group2->id;
        $this->createdHeadIds[] = $head1->id;
        $this->createdHeadIds[] = $head2->id;

        $entryId = DB::connection('dynamic')->table('bus_maintenance')->insertGetId([
            'vehicle_no' => "EDIT-VEH-1-{$suffix}",
            'maintenance_group_id' => $group1->id,
            'maintenance_head_id' => $head1->id,
            'invoice_date' => '2026-07-05',
            'maintenance_date' => '2026-07-05',
            'amount' => 1500,
            'remarks' => 'Initial note',
            'invoice_file' => 'existing-inv-' . $suffix . '.jpg',
            'created_at' => now(),
        ]);
        $this->createdBusMaintenanceIds[] = $entryId;

        $admin = $this->actingAsAdmin();

        // History page renders Edit button
        $admin->get('/bus-maintenance-entry')
            ->assertOk()
            ->assertSee('edit-bus-maintenance/' . $entryId);

        // Edit page pre-populates existing entry values
        $admin->get('/edit-bus-maintenance/' . $entryId)
            ->assertOk()
            ->assertSee('Edit Bus Maintenance')
            ->assertSee("EDIT-VEH-1-{$suffix}")
            ->assertSee('2026-07-05')
            ->assertSee('1500')
            ->assertSee('Initial note')
            ->assertSee('existing-inv-' . $suffix . '.jpg');

        // Submit update without uploading a new invoice -> preserves existing invoice_file
        $admin->post('/update-bus-maintenance/' . $entryId, [
            'vehicle_no' => "EDIT-VEH-2-{$suffix}",
            'maintenance_group_id' => $group2->id,
            'maintenance_head_id' => $head2->id,
            'invoice_date' => '2026-08-22',
            'amount' => 3200,
            'remarks' => 'Updated note',
        ])->assertRedirect(route('transport.bus.maintenance.form'));

        $updated = DB::connection('dynamic')->table('bus_maintenance')->where('id', $entryId)->first();
        $this->assertSame("EDIT-VEH-2-{$suffix}", $updated->vehicle_no);
        $this->assertSame((int) $group2->id, (int) $updated->maintenance_group_id);
        $this->assertSame((int) $head2->id, (int) $updated->maintenance_head_id);
        $this->assertSame('2026-08-22', $updated->invoice_date);
        $this->assertSame('2026-08-22', $updated->maintenance_date);
        $this->assertSame(3200, (int) $updated->amount);
        $this->assertSame('Updated note', $updated->remarks);
        $this->assertSame('existing-inv-' . $suffix . '.jpg', $updated->invoice_file);
    }

    public function test_bus_maintenance_print_supports_date_wise_and_group_wise_reports(): void
    {
        $suffix = (string) random_int(10000, 99999);
        $groupA = Maintenancegroupmaster::create(['maintenance_group_name' => "Print Engine {$suffix}"]);
        $groupB = Maintenancegroupmaster::create(['maintenance_group_name' => "Print Tyres {$suffix}"]);
        $headA = Maintenanceheadmaster::create([
            'maintenance_group_name' => "Print Engine {$suffix}",
            'maintenance_head_name' => "Oil {$suffix}",
        ]);
        $headB = Maintenanceheadmaster::create([
            'maintenance_group_name' => "Print Tyres {$suffix}",
            'maintenance_head_name' => "Wheel {$suffix}",
        ]);
        $this->createdGroupIds[] = $groupA->id;
        $this->createdGroupIds[] = $groupB->id;
        $this->createdHeadIds[] = $headA->id;
        $this->createdHeadIds[] = $headB->id;

        $id1 = DB::connection('dynamic')->table('bus_maintenance')->insertGetId([
            'vehicle_no' => "PRT-1-{$suffix}",
            'maintenance_group_id' => $groupA->id,
            'maintenance_head_id' => $headA->id,
            'invoice_date' => '2026-04-10',
            'maintenance_date' => '2026-04-10',
            'amount' => 1100,
            'created_at' => now(),
        ]);
        $id2 = DB::connection('dynamic')->table('bus_maintenance')->insertGetId([
            'vehicle_no' => "PRT-2-{$suffix}",
            'maintenance_group_id' => $groupB->id,
            'maintenance_head_id' => $headB->id,
            'invoice_date' => '2026-04-12',
            'maintenance_date' => '2026-04-12',
            'amount' => 2300,
            'created_at' => now(),
        ]);
        $id3 = DB::connection('dynamic')->table('bus_maintenance')->insertGetId([
            'vehicle_no' => "PRT-3-{$suffix}",
            'maintenance_group_id' => $groupA->id,
            'maintenance_head_id' => $headA->id,
            'invoice_date' => '2026-05-01',
            'maintenance_date' => '2026-05-01',
            'amount' => 900,
            'created_at' => now(),
        ]);
        array_push($this->createdBusMaintenanceIds, $id1, $id2, $id3);

        $admin = $this->actingAsAdmin();

        // History page renders Print Date Wise & Print Group Wise buttons and date/group filters
        $admin->get("/bus-maintenance-entry?date_from=2026-04-01&date_to=2026-04-30&group_id={$groupA->id}")
            ->assertOk()
            ->assertSee('Print Date Wise')
            ->assertSee('Print Group Wise')
            ->assertSee("PRT-1-{$suffix}")
            ->assertDontSee("PRT-2-{$suffix}")
            ->assertDontSee("PRT-3-{$suffix}");

        // Date-wise print filters within range and shows date section & grand total
        $admin->get("/print-bus-maintenance?print_mode=date_wise&date_from=2026-04-01&date_to=2026-04-30&search={$suffix}")
            ->assertOk()
            ->assertSee('Date-Wise Maintenance Records & Subtotals')
            ->assertSee('Date: 10-04-2026')
            ->assertSee('Date: 12-04-2026')
            ->assertDontSee("PRT-3-{$suffix}")
            ->assertSee('3,400.00');

        // Group-wise print groups entries by maintenance group and shows group subtotals & grand total
        $admin->get("/print-bus-maintenance?print_mode=group_wise&search={$suffix}")
            ->assertOk()
            ->assertSee('Group-Wise Maintenance Records & Subtotals')
            ->assertSee("Group: Print Engine {$suffix}")
            ->assertSee("Group: Print Tyres {$suffix}")
            ->assertSee('2,000.00')
            ->assertSee('2,300.00')
            ->assertSee('4,300.00');
    }
}
