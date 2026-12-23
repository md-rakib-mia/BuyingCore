<?php

namespace Tests\Feature;

use App\Models\Enquiry;
use App\Models\Style;
use App\Models\StyleFile;
use App\Models\User;
use App\Services\BomService;
use App\Services\EnquiryService;
use App\Services\TechPackService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

/** Style BOM costing and tech pack files. */
class TechPackTest extends TestCase
{
    private function style(?User $customer = null): Style
    {
        $customer ??= $this->customer();
        $enquiry = app(EnquiryService::class)->create($customer, [
            'title' => 'Polo programme', 'description' => 'x', 'target_date' => today()->addDays(90)->toDateString(),
            'styles' => [['name' => 'Basic polo', 'garment_type' => 'polo', 'fabric' => 'pique', 'colors' => 'Navy', 'size_range' => 'S-XL', 'quantity' => '500', 'target_price' => '190.00']],
        ], $customer);

        return $enquiry->styles()->firstOrFail();
    }

    private function line(array $over = []): array
    {
        return $over + ['category' => 'fabric', 'description' => 'Pique 220gsm', 'unit' => 'kg', 'consumption' => '0.2500', 'wastage_percent' => '5', 'unit_price' => '480'];
    }

    private function bom(): BomService
    {
        return app(BomService::class);
    }

    private function fails(callable $fn, string $key): ValidationException
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors(), 'got: '.json_encode($e->errors()));

            return $e;
        }
        $this->fail("no validation error on [{$key}]");
    }

    // ---------------------------------------------------------------- BOM maths

    public function test_line_cost_is_exact_and_rounded_once_half_up(): void
    {
        // 0.25 kg x 1.05 x 480 = 126.00
        $this->assertSame(12600, BomService::lineCostMinor('0.2500', '5.00', '480.0000'));
        // 1 x 1.00 x 0.005 BDT = 0.005 -> half-up to 0.01 (1 paisa)
        $this->assertSame(1, BomService::lineCostMinor('1', '0', '0.005'));
        // just under half a paisa rounds down
        $this->assertSame(0, BomService::lineCostMinor('1', '0', '0.0049'));
        // 0.3333 m x 1.075 x 12.3456 = 4.42357... BDT -> 4.42
        $this->assertSame(442, BomService::lineCostMinor('0.3333', '7.50', '12.3456'));
        // extremes do not overflow: 99.9999 x 2.00 x 9999.9999 = 1,999,997.98000002 (worked by hand)
        $this->assertSame(199999798, BomService::lineCostMinor('99.9999', '100', '9999.9999'));
    }

    public function test_saving_a_bom_totals_the_rounded_lines(): void
    {
        $style = $this->style();
        $total = $this->bom()->save($style, ['lines' => [
            $this->line(),
            $this->line(['category' => 'trims', 'description' => 'Buttons', 'unit' => 'pcs', 'consumption' => '3', 'wastage_percent' => '2', 'unit_price' => '1.2']),
            $this->line(['category' => 'packaging', 'description' => 'Poly bag', 'unit' => 'pcs', 'consumption' => '1', 'wastage_percent' => '', 'unit_price' => '0.85']),
        ]], $this->admin());

        // 126.00 + (3 x 1.02 x 1.2 = 3.6720 -> 3.67) + 0.85
        $this->assertSame(12600 + 367 + 85, $total);
        $totals = $this->bom()->totals($style->fresh());
        $this->assertSame(12600, $totals['fabric']);
        $this->assertSame(367, $totals['trims']);
        $this->assertSame(13052, $totals['total']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'bom.saved']);
    }

    public function test_saving_replaces_the_previous_lines(): void
    {
        $style = $this->style();
        $this->bom()->save($style, ['lines' => [$this->line(), $this->line(['description' => 'Rib'])]], $this->admin());
        $this->bom()->save($style, ['lines' => [$this->line(['description' => 'Rib only'])]], $this->admin());

        $this->assertSame(['Rib only'], $style->bomLines()->pluck('description')->all());
    }

    public function test_bad_bom_input_is_refused_and_saves_nothing(): void
    {
        $style = $this->style();
        $admin = $this->admin();
        $this->bom()->save($style, ['lines' => [$this->line()]], $admin);

        $cases = [
            'lines.0.category' => ['category' => 'cm'],
            'lines.0.description' => ['description' => ' '],
            'lines.0.unit' => ['unit' => 'barrel'],
            'lines.0.consumption' => ['consumption' => '0'],
            'lines.0.consumption ' => ['consumption' => '100'],
            'lines.0.consumption  ' => ['consumption' => '0.12345'],
            'lines.0.consumption   ' => ['consumption' => '-1'],
            'lines.0.wastage_percent' => ['wastage_percent' => '100.01'],
            'lines.0.wastage_percent ' => ['wastage_percent' => 'abc'],
            'lines.0.unit_price' => ['unit_price' => '0'],
            'lines.0.unit_price ' => ['unit_price' => '10000'],
            'lines.0.unit_price  ' => ['unit_price' => '1.23456'],
            'lines.0.unit_price   ' => ['consumption' => '0.0001', 'unit_price' => '1'], // costs 0.0001 BDT: under one paisa
        ];

        foreach ($cases as $key => $over) {
            $this->fails(fn () => $this->bom()->save($style, ['lines' => [$this->line($over)]], $admin), trim($key));
        }

        $dup = $this->fails(fn () => $this->bom()->save($style, ['lines' => [$this->line(), $this->line(['unit_price' => '500'])]], $admin), 'lines.1.description');
        $this->assertNotEmpty($dup->errors());

        $this->assertSame(1, $style->bomLines()->count());
        $this->assertSame(12600, $this->bom()->totals($style->fresh())['total']);
    }

    public function test_too_many_lines_are_refused(): void
    {
        $lines = [];
        for ($i = 0; $i <= BomService::MAX_LINES; $i++) {
            $lines[] = $this->line(['description' => 'Item '.$i]);
        }
        $this->fails(fn () => $this->bom()->save($this->style(), ['lines' => $lines], $this->admin()), 'lines');
    }

    public function test_a_converted_or_closed_enquiry_cannot_change_its_bom(): void
    {
        $style = $this->style();
        Enquiry::query()->whereKey($style->enquiry_id)->update(['status' => Enquiry::STATUS_CLOSED]);
        $this->fails(fn () => $this->bom()->save($style->fresh(), ['lines' => [$this->line()]], $this->admin()), 'lines');
    }

    // ---------------------------------------------------------------- files

    private function pdf(string $name = 'tech.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
    }

    private function office(string $name, string $mainPart): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ofc');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString($mainPart, '<x/>');
        $zip->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_a_real_pdf_is_stored_privately_under_a_random_name(): void
    {
        Storage::fake('local');
        $style = $this->style();

        $row = app(TechPackService::class)->upload($style, $this->pdf('My Tech Pack v2.pdf'), 'techpack', $this->admin());

        $this->assertSame('My Tech Pack v2.pdf', $row->original_name);
        $this->assertMatchesRegularExpression('#^style-files/'.$style->id.'/[0-9a-f]{40}\.pdf$#', $row->stored_path);
        Storage::disk('local')->assertExists($row->stored_path);
        $this->assertSame(64, strlen($row->sha256));
        $this->assertDatabaseHas('activity_logs', ['action' => 'techpack.uploaded']);
    }

    public function test_office_files_must_really_be_office_packages(): void
    {
        Storage::fake('local');
        $style = $this->style();
        $svc = app(TechPackService::class);
        $admin = $this->admin();

        $svc->upload($style, $this->office('bom.xlsx', 'xl/workbook.xml'), 'spec', $admin);
        $svc->upload($style, $this->office('notes.docx', 'word/document.xml'), 'spec', $admin);

        // a zip that is neither, renamed to .docx
        $this->fails(fn () => $svc->upload($style, $this->office('fake.docx', 'evil.txt'), 'spec', $admin), 'file');
        // an xlsx package renamed to .docx
        $this->fails(fn () => $svc->upload($style, $this->office('swapped.docx', 'xl/workbook.xml'), 'spec', $admin), 'file');
        $this->assertSame(2, $style->files()->count());
    }

    public function test_dangerous_or_mismatched_files_are_refused(): void
    {
        Storage::fake('local');
        $style = $this->style();
        $svc = app(TechPackService::class);
        $admin = $this->admin();

        $bad = [
            UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>'),
            UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"/>'),
            UploadedFile::fake()->createWithContent('pack.zip', 'PK'),
            UploadedFile::fake()->createWithContent('fake.pdf', '<html><script>alert(1)</script></html>'),
            UploadedFile::fake()->createWithContent('fake.png', 'not a png'),
            UploadedFile::fake()->createWithContent('empty.pdf', ''),
            UploadedFile::fake()->createWithContent('noext', "%PDF-1.4\n"),
            UploadedFile::fake()->createWithContent('double.pdf.php', "%PDF-1.4\n"),
        ];

        foreach ($bad as $file) {
            $this->fails(fn () => $svc->upload($style, $file, 'techpack', $admin), 'file');
        }

        $this->fails(fn () => $svc->upload($style, $this->pdf(), 'weird', $admin), 'kind');
        $this->fails(fn () => $svc->upload($style, null, 'techpack', $admin), 'file');
        $this->assertSame(0, $style->files()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_size_and_count_limits(): void
    {
        Storage::fake('local');
        $style = $this->style();
        $svc = app(TechPackService::class);
        $admin = $this->admin();

        $big = UploadedFile::fake()->createWithContent('big.pdf', "%PDF-1.4\n".str_repeat('a', TechPackService::MAX_BYTES));
        $this->fails(fn () => $svc->upload($style, $big, 'techpack', $admin), 'file');

        for ($i = 0; $i < TechPackService::MAX_FILES; $i++) {
            $svc->upload($style, $this->pdf("f{$i}.pdf"), 'other', $admin);
        }
        $this->fails(fn () => $svc->upload($style, $this->pdf('one-more.pdf'), 'other', $admin), 'file');
        $this->assertSame(TechPackService::MAX_FILES, $style->files()->count());
        $this->assertCount(TechPackService::MAX_FILES, Storage::disk('local')->allFiles(), 'a refused upload must not leave a file behind');
    }

    public function test_hostile_file_names_are_neutralised(): void
    {
        Storage::fake('local');
        $style = $this->style();

        $row = app(TechPackService::class)->upload($style, $this->pdf('../../etc/<b>pass"wd</b>;rm -rf.pdf'), 'techpack', $this->admin());

        $this->assertStringNotContainsString('/', $row->original_name);
        $this->assertStringNotContainsString('<', $row->original_name);
        $this->assertStringNotContainsString('"', $row->original_name);
        $this->assertStringEndsWith('.pdf', $row->original_name);
        $this->assertStringStartsWith('style-files/', $row->stored_path);
    }

    public function test_deleting_removes_the_row_and_the_file_and_is_locked_after_conversion(): void
    {
        Storage::fake('local');
        $style = $this->style();
        $svc = app(TechPackService::class);
        $admin = $this->admin();

        $row = $svc->upload($style, $this->pdf(), 'techpack', $admin);
        $svc->delete($row, $admin);
        Storage::disk('local')->assertMissing($row->stored_path);
        $this->assertSame(0, $style->files()->count());
        $svc->delete($row, $admin); // deleting twice is harmless

        $keep = $svc->upload($style, $this->pdf('keep.pdf'), 'techpack', $admin);
        Enquiry::query()->whereKey($style->enquiry_id)->update(['status' => Enquiry::STATUS_CONVERTED]);
        $this->fails(fn () => $svc->delete($keep->fresh(), $admin), 'file');
        $this->fails(fn () => $svc->upload($style->fresh(), $this->pdf('late.pdf'), 'techpack', $admin), 'file');
        Storage::disk('local')->assertExists($keep->stored_path);
    }

    // ---------------------------------------------------------------- HTTP

    public function test_only_merchandising_staff_reach_the_pages_and_customers_never_do(): void
    {
        Storage::fake('local');
        $customer = $this->customer();
        $style = $this->style($customer);
        $file = app(TechPackService::class)->upload($style, $this->pdf(), 'techpack', $this->admin());
        $allowed = $this->staff(['merchandising']);
        $denied = $this->staff(['orders', 'commercial']);

        $urls = [route('admin.techpack.edit', $style), route('admin.techpack.download', $file)];
        foreach ($urls as $url) {
            $this->actingAs($allowed)->get($url)->assertOk();
            $this->actingAs($denied)->get($url)->assertForbidden();
            $this->actingAs($customer)->get($url)->assertStatus(403);
        }

        $this->actingAs($denied)->post(route('admin.techpack.upload', $style), ['kind' => 'techpack', 'file' => $this->pdf()])->assertForbidden();
        $this->actingAs($customer)->delete(route('admin.techpack.delete', $file))->assertStatus(403);
        $this->assertSame(1, $style->files()->count());
    }

    public function test_download_is_an_attachment_with_the_label_name_and_safe_headers(): void
    {
        Storage::fake('local');
        $style = $this->style();
        $file = app(TechPackService::class)->upload($style, $this->pdf('Spec Sheet.pdf'), 'spec', $this->admin());

        $res = $this->actingAs($this->staff(['merchandising']))->get(route('admin.techpack.download', $file));

        $res->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Spec Sheet.pdf', (string) $res->headers->get('Content-Disposition'));

        Storage::disk('local')->delete($file->stored_path);
        $this->actingAs($this->staff(['merchandising']))->get(route('admin.techpack.download', $file))->assertNotFound();
    }

    public function test_the_browser_flow_for_upload_bom_and_cost_sheet_prefill(): void
    {
        Storage::fake('local');
        $staff = $this->staff(['merchandising']);
        $style = $this->style();

        $this->actingAs($staff)->post(route('admin.techpack.upload', $style), ['kind' => 'techpack', 'file' => $this->pdf('a.pdf')])->assertRedirect(route('admin.techpack.edit', $style));
        $this->assertSame(1, $style->files()->count());

        $this->actingAs($staff)->put(route('admin.techpack.bom', $style), ['lines' => [
            0 => $this->line(),
            1 => ['category' => 'fabric', 'description' => '', 'unit' => 'kg', 'consumption' => '', 'wastage_percent' => '', 'unit_price' => ''], // spare row
            2 => $this->line(['category' => 'trims', 'description' => 'Buttons', 'unit' => 'pcs', 'consumption' => '3', 'wastage_percent' => '2', 'unit_price' => '1.2']),
        ]])->assertRedirect(route('admin.techpack.edit', $style));
        $this->assertSame(2, $style->bomLines()->count());

        $this->actingAs($staff)->get(route('admin.techpack.edit', $style))->assertOk()->assertSee('129.67');

        // a bad row comes back with its error and the typed input, and saves nothing new
        $this->actingAs($staff)->from(route('admin.techpack.edit', $style))->put(route('admin.techpack.bom', $style), ['lines' => [0 => $this->line(['unit_price' => '1.23456'])]])
            ->assertRedirect(route('admin.techpack.edit', $style))->assertSessionHasErrors('lines.0.unit_price');
        $this->assertSame(2, $style->bomLines()->count());

        // cost sheet form pre-filled from the BOM; nothing is saved by viewing it
        $this->actingAs($staff)->get(route('admin.costings.edit', [$style, 'from_bom' => 1]))->assertOk()
            ->assertSee('Pique 220gsm')->assertSee('126.00')->assertSee('Buttons')->assertSee('3.67')->assertSee('Nothing is saved until');
        $this->assertNull($style->fresh()->costing);
    }

    public function test_prefill_keeps_non_material_lines_of_a_saved_cost_sheet(): void
    {
        $staff = $this->staff(['merchandising']);
        $style = $this->style();
        app(\App\Services\CostingService::class)->save($style, ['margin_percent' => '10', 'items' => [
            ['category' => 'fabric', 'description' => 'Old fabric guess', 'cost_per_piece' => '999.00'],
            ['category' => 'cm', 'description' => 'Cutting and making', 'cost_per_piece' => '35.50'],
        ]], $this->admin());
        $this->bom()->save($style, ['lines' => [$this->line()]], $this->admin());

        $this->actingAs($staff)->get(route('admin.costings.edit', [$style, 'from_bom' => 1]))->assertOk()
            ->assertSee('Pique 220gsm')->assertSee('Cutting and making')->assertDontSee('Old fabric guess');
        // the saved sheet is untouched until the form is posted
        $this->assertSame('999.00', (string) $style->fresh()->costing->items()->where('category', 'fabric')->value('cost_per_piece'));
    }
}
