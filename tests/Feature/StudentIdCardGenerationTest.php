<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IdCard\IdCardFormatRegistry;
use App\Services\PermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentIdCardGenerationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'dynamic',
            'database.connections.dynamic' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('dynamic');
        DB::setDefaultConnection('dynamic');

        Schema::connection('dynamic')->create('student_registration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('form_number')->nullable();
            $table->string('scholar_no')->nullable();
            $table->string('student_name')->nullable();
            $table->unsignedInteger('class_id')->nullable();
            $table->string('class_name')->nullable();
            $table->string('section_name')->nullable();
            $table->string('date_of_birth')->nullable();
            $table->string('mobile_number')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('session_name')->nullable();
            $table->string('student_image_url')->nullable();
            $table->string('type')->nullable();
            $table->string('status')->nullable();
            $table->boolean('is_archived')->nullable();
            $table->integer('next_year')->nullable();
            $table->text('json_str')->nullable();
        });

        Schema::connection('dynamic')->create('class_name', function (Blueprint $table) {
            $table->increments('id');
            $table->string('class_name');
        });

        Schema::connection('dynamic')->create('classes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('class_name');
            $table->string('section_name')->nullable();
        });

        Schema::connection('dynamic')->create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('type')->nullable();
            $table->string('role')->nullable();
        });

        Schema::connection('dynamic')->create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::connection('dynamic')->create('model_has_roles', function (Blueprint $table) {
            $table->unsignedInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::connection('dynamic')->create('role_menus', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('role_id');
            $table->text('menu');
        });

        DB::connection('dynamic')->table('class_name')->insert([
            ['class_name' => '02'],
            ['class_name' => '06'],
        ]);

        DB::connection('dynamic')->table('classes')->insert([
            ['id' => 1, 'class_name' => '02', 'section_name' => 'Ramanujan'],
            ['id' => 2, 'class_name' => '06', 'section_name' => 'Aryabhatta'],
        ]);

        DB::connection('dynamic')->table('student_registration')->insert([
            [
                'id' => 101,
                'scholar_no' => '8228',
                'student_name' => 'Ghanavi Bariya',
                'class_id' => 1,
                'class_name' => '02',
                'section_name' => 'Ramanujan',
                'date_of_birth' => '2019-08-26',
                'mobile_number' => '9755568448',
                'session_name' => '2026_2027',
                'type' => 's',
                'is_archived' => 0,
                'next_year' => 0,
                'json_str' => json_encode([
                    'fathername_prefix' => 'Mr.',
                    'fathername' => 'Chandrabhanu Bariya',
                    'mothername_prefix' => 'Mrs.',
                    'mothername' => 'Payal Bariya',
                    'blood_group' => 'O+',
                    'present_address' => '18-C, Shiv Sagar Colony, Gamlewali Puliya',
                ]),
            ],
            [
                'id' => 102,
                'scholar_no' => '8229',
                'student_name' => 'Aarav Sharma',
                'class_id' => 2,
                'class_name' => '06',
                'section_name' => 'Aryabhatta',
                'date_of_birth' => '2015-05-10',
                'mobile_number' => '9893000001',
                'session_name' => '2026_2027',
                'type' => 's',
                'is_archived' => 0,
                'next_year' => 0,
                'json_str' => json_encode([
                    'fathername' => 'Rajesh Sharma',
                    'present_address' => '22, Lokmanya Nagar, Indore',
                ]),
            ],
        ]);

        $admin = new User();
        $admin->id = 1;
        $admin->name = 'Admin';
        $admin->email = 'admin@example.com';
        $admin->type = 'a';
        $admin->role = 'Admin';
        $this->actingAs($admin);
    }

    public function test_portrait_cbse_format_has_exact_cr80_specifications(): void
    {
        $registry = app(IdCardFormatRegistry::class);
        $format = $registry->get('portrait_cbse');
        $dims = $format->dimensions();

        $this->assertSame('Portrait CBSE School ID Card', $format->name());
        $this->assertSame('portrait', $format->orientation());
        $this->assertEquals(54.0, $dims['width_mm']);
        $this->assertEquals(85.6, $dims['height_mm']);
        $this->assertSame(638, $dims['width_px_300dpi']);
        $this->assertSame(1011, $dims['height_px_300dpi']);
        $this->assertEquals(3.2, $dims['corner_radius_mm']);
        $this->assertEquals(25.0, $dims['photo_width_mm']);
        $this->assertEquals(30.0, $dims['photo_height_mm']);
    }

    public function test_sidebar_and_permissions_include_student_management_id_card_generation(): void
    {
        $admin = auth()->user();
        $this->assertTrue(PermissionService::can('view', 'student-id-cards.index', $admin));

        $scholars = collect(config('sidebar'))->firstWhere('title', 'Scholars');
        $this->assertNotNull($scholars);

        $studentMgmt = collect($scholars['children'] ?? [])->firstWhere('title', 'Student Management');
        $this->assertNotNull($studentMgmt);

        $idCardMenu = collect($studentMgmt['children'] ?? [])->firstWhere('title', 'ID Card Generation');
        $this->assertNotNull($idCardMenu);
        $this->assertSame('student-id-cards.index', $idCardMenu['route']);
    }

    public function test_id_card_index_filters_by_class_section_and_scholar_no(): void
    {
        $resp = $this->get(route('student-id-cards.index', [
            'academic_session' => '2026_2027',
            'class_name' => '02',
            'section_name' => 'Ramanujan',
            'scholar_no' => '8228',
        ]));

        $resp->assertStatus(200);
        $resp->assertSee('GHANAVI BARIYA');
        $resp->assertSee('8228');
        $resp->assertSee('cfg_logo_path', false);
        $resp->assertSee('cfg_signature_path', false);
        $resp->assertSee('header-logo.png', false);
        $resp->assertSee('signature-removebg-preview.png', false);
        $resp->assertDontSee('AARAV SHARMA');
    }

    public function test_preview_renders_single_and_multiple_cards_with_exact_dimensions(): void
    {
        $resp = $this->post(route('student-id-cards.preview'), [
            'format' => 'portrait_cbse',
            'academic_session' => '2026_2027',
            'student_ids' => '101,102',
            'layout_mode' => 'a4',
            'show_mother_name' => '1',
            'show_dob' => '1',
            'show_blood_group' => '1',
        ]);

        $resp->assertStatus(200);
        $resp->assertSee('54 x 85.6 mm', false);
        $resp->assertSee('GHANAVI BARIYA');
        $resp->assertSee('AARAV SHARMA');
        $resp->assertSee('II-RAMANUJAN');
        $resp->assertSee('Mr. Chandrabhanu Bariya');
        $resp->assertSee('Mrs. Payal Bariya');
        $resp->assertSee('26-08-2019');
        $resp->assertSee('O+');
        $resp->assertSee('9755568448');

        $fragmentResp = $this->get(route('student-id-cards.preview-single', [
            'student_id' => 101,
            'academic_session' => '2026_2027',
        ]));
        $fragmentResp->assertStatus(200);
        $fragmentResp->assertSee('GHANAVI BARIYA');
        $fragmentResp->assertSee('width: 54mm; height: 85.6mm;', false);
    }

    public function test_pdf_generation_outputs_valid_cr80_and_a4_pdfs(): void
    {
        // CR80 exact 54 x 85.6 mm PDF (153.07 x 242.65 pt)
        $cardPdfResp = $this->post(route('student-id-cards.pdf'), [
            'format' => 'portrait_cbse',
            'academic_session' => '2026_2027',
            'student_ids' => '101',
            'layout_mode' => 'card',
        ]);

        $cardPdfResp->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $cardPdfResp->headers->get('content-type'));
        $cardBytes = $cardPdfResp->getContent();
        $this->assertStringStartsWith('%PDF-', $cardBytes);
        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[\s*0(\.0+)?\s+0(\.0+)?\s+153\.0[0-9]*\s+242\.6[0-9]*\s*\]/', $cardBytes);

        // A4 Bulk Sheet PDF
        $a4PdfResp = $this->post(route('student-id-cards.pdf'), [
            'format' => 'portrait_cbse',
            'academic_session' => '2026_2027',
            'student_ids' => '101,102',
            'layout_mode' => 'a4',
        ]);

        $a4PdfResp->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $a4PdfResp->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $a4PdfResp->getContent());
    }

    public function test_admin_can_save_and_reload_logo_and_card_settings_persistently(): void
    {
        Storage::fake('local');

        $saveResp = $this->postJson(route('student-id-cards.save-settings'), [
            'format' => 'portrait_cbse',
            'school_name' => 'LVN PUBLIC ACADEMY',
            'school_address' => 'Indore Campus',
            'affiliation_no' => 'CBSE Aff. 999999',
            'logo_path' => 'assets/backend/images/LVN-logo.png',
            'accent_primary' => '#123456',
            'accent_secondary' => '#654321',
            'show_mother_name' => true,
            'show_blood_group' => true,
            'show_dob' => true,
            'show_address' => false,
        ]);

        $saveResp->assertStatus(200);
        $saveResp->assertJson(['success' => true]);

        // Reloading /student-id-cards without query overrides should restore saved settings & logo
        $reloadResp = $this->get(route('student-id-cards.index'));
        $reloadResp->assertStatus(200);
        $reloadResp->assertSee('value="LVN PUBLIC ACADEMY"', false);
        $reloadResp->assertSee('value="Indore Campus"', false);
        $reloadResp->assertSee('value="#123456"', false);
        $reloadResp->assertSee('value="assets/backend/images/LVN-logo.png"', false);

        // Preview with only student_ids should automatically use the saved settings
        $previewResp = $this->post(route('student-id-cards.preview'), [
            'student_ids' => '101',
            'academic_session' => '2026_2027',
        ]);
        $previewResp->assertStatus(200);
        $previewResp->assertSee('Indore Campus');
        $previewResp->assertSee('Mrs. Payal Bariya');
        $previewResp->assertSee('O+');

        // Reset restores defaults
        $resetResp = $this->postJson(route('student-id-cards.reset-settings'), [
            'format' => 'portrait_cbse',
        ]);
        $resetResp->assertStatus(200);
        $reloadAfterReset = $this->get(route('student-id-cards.index'));
        $reloadAfterReset->assertSee('value="LOKMANYA VIDYA NIKETAN"', false);
    }

    public function test_admin_can_upload_and_persist_principal_signature(): void
    {
        Storage::fake('local');

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $tmpFile = tempnam(sys_get_temp_dir(), 'sig');
        file_put_contents($tmpFile, $pngBinary);
        $uploadedFile = new \Illuminate\Http\UploadedFile($tmpFile, 'principal-sign.png', 'image/png', null, true);

        $uploadResp = $this->post(route('student-id-cards.upload-signature'), [
            'format' => 'portrait_cbse',
            'signature_file' => $uploadedFile,
        ], ['X-Requested-With' => 'XMLHttpRequest']);

        $uploadResp->assertStatus(200);
        $json = $uploadResp->json();
        $this->assertStringStartsWith('storage/id_card_signatures/', $json['signature_path'] ?? '');

        $uploadedFullPath = storage_path('app/public/id_card_signatures/' . basename($json['signature_path']));
        $this->assertFileExists($uploadedFullPath);

        // Clean up test file after confirming persistence on GET /student-id-cards
        $reloadResp = $this->get(route('student-id-cards.index'));
        $reloadResp->assertStatus(200);
        $reloadResp->assertSee($json['signature_path'], false);

        @unlink($uploadedFullPath);
        @unlink($tmpFile);
    }

    public function test_admin_can_single_and_bulk_delete_students_from_id_card_list_and_restore(): void
    {
        Storage::fake('local');

        // Confirm buttons appear on /student-id-cards
        $initial = $this->get(route('student-id-cards.index', [
            'academic_session' => '2026_2027',
            'show_all' => '1',
        ]));
        $initial->assertStatus(200);
        $initial->assertSee('Delete Selected');
        $initial->assertSee('id="step3SearchInput"', false);
        $initial->assertSee('GHANAVI BARIYA');
        $initial->assertSee('AARAV SHARMA');

        // Single delete student 101 from list
        $singleDelete = $this->postJson(route('student-id-cards.delete'), [
            'academic_session' => '2026_2027',
            'student_ids' => [101],
        ]);
        $singleDelete->assertStatus(200);
        $singleDelete->assertJson([
            'success' => true,
            'removed_count' => 1,
            'excluded_count' => 1,
        ]);

        // Underlying student_registration record must still exist in DB
        $this->assertNotNull(DB::connection('dynamic')->table('student_registration')->where('id', 101)->first());

        $afterSingle = $this->get(route('student-id-cards.index', [
            'academic_session' => '2026_2027',
            'show_all' => '1',
        ]));
        $afterSingle->assertStatus(200);
        $afterSingle->assertDontSee('id="student-row-101"', false);
        $afterSingle->assertSee('id="student-row-102"', false);
        $afterSingle->assertSee('Restore Removed (1)');

        // Bulk delete remaining student 102
        $bulkDelete = $this->postJson(route('student-id-cards.delete'), [
            'academic_session' => '2026_2027',
            'student_ids' => [101, 102],
        ]);
        $bulkDelete->assertStatus(200);
        $bulkDelete->assertJson(['success' => true, 'excluded_count' => 2]);

        $afterBulk = $this->get(route('student-id-cards.index', [
            'academic_session' => '2026_2027',
            'show_all' => '1',
        ]));
        $afterBulk->assertStatus(200);
        $afterBulk->assertDontSee('id="student-row-101"', false);
        $afterBulk->assertDontSee('id="student-row-102"', false);

        // Restore all excluded students
        $restoreResp = $this->postJson(route('student-id-cards.restore'), [
            'academic_session' => '2026_2027',
        ]);
        $restoreResp->assertStatus(200);

        $afterRestore = $this->get(route('student-id-cards.index', [
            'academic_session' => '2026_2027',
            'show_all' => '1',
        ]));
        $afterRestore->assertStatus(200);
        $afterRestore->assertSee('id="student-row-101"', false);
        $afterRestore->assertSee('id="student-row-102"', false);
    }
}
