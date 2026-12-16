
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class StudentPhotoUploadTest extends TestCase
{
    /** @var array<int, string> */
    private array $createdPhotoFiles = [];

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
        ]);

        DB::connection('dynamic')->table('classes')->insert([
            ['id' => 1, 'class_name' => '02', 'section_name' => 'Ramanujan'],
        ]);

        DB::connection('dynamic')->table('student_registration')->insert([
            [
                'id' => 201,
                'scholar_no' => '990101',
                'student_name' => 'Test Scholar One',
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
                    'fathername' => 'Ramesh One',
                    'mothername_prefix' => 'Mrs.',
                    'mothername' => 'Sita One',
                    'present_address' => 'Indore',
                ]),
            ],
            [
                'id' => 202,
                'scholar_no' => '990102',
                'student_name' => 'Test Scholar Two',
                'class_id' => 1,
                'class_name' => '02',
                'section_name' => 'Ramanujan',
                'date_of_birth' => '2018-04-12',
                'mobile_number' => '9893000002',
                'session_name' => '2026_2027',
                'type' => 's',
                'is_archived' => 0,
                'next_year' => 0,
                'json_str' => json_encode([
                    'fathername' => 'Suresh Two',
                    'present_address' => 'Indore',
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

    protected function tearDown(): void
    {
        foreach ($this->createdPhotoFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    private function makePngBytes(): string
    {
        $img = imagecreatetruecolor(40, 50);
        $bg = imagecolorallocate($img, 30, 80, 140);
        imagefill($img, 0, 0, $bg);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    private function makeJpegBytes(): string
    {
        $img = imagecreatetruecolor(40, 50);
        $bg = imagecolorallocate($img, 180, 60, 40);
        imagefill($img, 0, 0, $bg);
        ob_start();
        imagejpeg($img, null, 90);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    public function test_individual_photo_upload_saves_centrally_replaces_old_variant_and_serves_file(): void
    {
        $jpgUpload = UploadedFile::fake()->image('portrait.jpg', 120, 150);

        $firstResponse = $this->postJson(route('student-id-cards.upload-photo'), [
            'student_id' => 201,
            'photo' => $jpgUpload,
            'academic_session' => '2026_2027',
        ]);

        $firstResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.student_id', 201)
            ->assertJsonPath('data.scholar_no', '990101')
            ->assertJsonPath('data.student_image_url', 'storage/student_photos/990101.jpg');

        $oldPath = storage_path('app/public/student_photos/990101.jpg');
        $this->createdPhotoFiles[] = $oldPath;
        $this->assertFileExists($oldPath);

        // Replace with PNG and confirm old .jpg variant is removed and DB points to .png
        $pngUpload = UploadedFile::fake()->image('portrait.png', 120, 150);
        $secondResponse = $this->postJson(route('student-id-cards.upload-photo'), [
            'student_id' => 201,
            'photo' => $pngUpload,
            'academic_session' => '2026_2027',
        ]);

        $secondResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.student_image_url', 'storage/student_photos/990101.png');

        $newPath = storage_path('app/public/student_photos/990101.png');
        $this->createdPhotoFiles[] = $newPath;

        $this->assertFileDoesNotExist($oldPath);
        $this->assertFileExists($newPath);

        $dbPath = DB::connection('dynamic')
            ->table('student_registration')
            ->where('id', 201)
            ->value('student_image_url');
        $this->assertSame('storage/student_photos/990101.png', $dbPath);

        // Verify central photo serving route serves the image even without public/storage symlink
        $serveResponse = $this->get('/storage/student_photos/990101.png');
        $serveResponse->assertOk();
    }

    public function test_bulk_zip_upload_matches_by_scholar_no_reports_summary_and_never_creates_students(): void
    {
        $tempZipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_bulk_photos_' . uniqid() . '.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $zip->addFromString('990101.jpg', $this->makeJpegBytes());
        $zip->addFromString('nested/990102.png', $this->makePngBytes());
        // Duplicate for same scholar number
        $zip->addFromString('nested/990101.png', $this->makePngBytes());
        // Unmatched scholar number
        $zip->addFromString('888999.jpg', $this->makeJpegBytes());
        // Unsupported/invalid files
        $zip->addFromString('990102.txt', 'not an image');
        $zip->addFromString('777777.jpg', 'corrupted-bytes-not-valid-image');
        $zip->close();

        $uploadedZip = new UploadedFile($tempZipPath, 'bulk_photos.zip', 'application/zip', null, true);

        $response = $this->postJson(route('student-id-cards.bulk-upload-photos'), [
            'photos_zip' => $uploadedZip,
            'academic_session' => '2026_2027',
        ]);

        @unlink($tempZipPath);

        $this->createdPhotoFiles[] = storage_path('app/public/student_photos/990101.jpg');
        $this->createdPhotoFiles[] = storage_path('app/public/student_photos/990102.png');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.uploaded_count', 2)
            ->assertJsonPath('summary.unmatched_count', 1)
            ->assertJsonPath('summary.duplicate_count', 1)
            ->assertJsonPath('summary.failed_count', 2);

        $this->assertSame(
            2,
            DB::connection('dynamic')->table('student_registration')->count(),
            'Bulk upload must never create new student records.'
        );

        $this->assertSame(
            'storage/student_photos/990101.jpg',
            DB::connection('dynamic')->table('student_registration')->where('id', 201)->value('student_image_url')
        );
        $this->assertSame(
            'storage/student_photos/990102.png',
            DB::connection('dynamic')->table('student_registration')->where('id', 202)->value('student_image_url')
        );
    }

    public function test_central_photo_is_reused_across_id_card_registration_edit_and_fees_views(): void
    {
        $targetDir = storage_path('app/public/student_photos');
        if (!is_dir($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }
        $photoPath = $targetDir . DIRECTORY_SEPARATOR . '990101.png';
        file_put_contents($photoPath, $this->makePngBytes());
        $this->createdPhotoFiles[] = $photoPath;

        DB::connection('dynamic')->table('student_registration')
            ->where('id', 201)
            ->update(['student_image_url' => 'storage/student_photos/990101.png']);

        // 1. ID Card Preview
        $idPreview = $this->post(route('student-id-cards.preview'), [
            'format' => 'portrait_cbse',
            'academic_session' => '2026_2027',
            'student_ids' => '201',
            'layout_mode' => 'card',
        ]);
        $idPreview->assertOk()->assertSee('storage/student_photos/990101.png', false);

        $studentRow = DB::connection('dynamic')->table('student_registration')->where('id', 201)->first();

        // 2. Registration View renders centralized student_image_url
        $regHtml = view('backend.student_registrations.registrationview', [
            'each_inq' => $studentRow,
            'all_inquiry' => collect([$studentRow]),
            'states' => [],
        ])->render();
        $this->assertStringContainsString('storage/student_photos/990101.png', $regHtml);

        // 3. Student Edit View renders centralized student_image_url
        $editHtml = view('backend.student_registrations.edit_registration', [
            'each_inq' => $studentRow,
            'all_inquiry' => collect([$studentRow]),
            'classlist' => collect(),
            'student_data' => collect(),
            'session_data' => collect(),
            'caste' => collect(),
            'religion' => collect(),
            'languages' => collect(),
            'states' => [],
            'vehicallist' => collect(),
            'student_driver' => collect(),
        ])->render();
        $this->assertStringContainsString('storage/student_photos/990101.png', $editHtml);

        // 4. Fees Master View renders centralized student_image_url
        $feesHtml = view('backend.student_registrations.feesmasterview', [
            'each_inq' => $studentRow,
            'all_inquiry' => collect([$studentRow]),
            'total_pending_amount' => 0,
            'student_data' => collect(),
            'fees_types' => collect(),
            'challan_data' => collect(),
            'course_fees_head_orders_list_arr' => [],
            'late_fees_master' => null,
            'lump_sum_fees' => 0,
            'total_fees_amount' => 0,
            'fees_discount' => 0,
            'net_fees_amount' => 0,
            'paid_fees_amount' => 0,
            'pending_fees_amount' => 0,
            'student_lumpsum_status' => 0,
        ])->render();
        $this->assertStringContainsString('storage/student_photos/990101.png', $feesHtml);
    }
}
