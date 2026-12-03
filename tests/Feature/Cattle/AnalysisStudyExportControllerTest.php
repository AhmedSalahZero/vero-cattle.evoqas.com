<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyExportControllerTest — the Excel and Board pack addresses of phase F9
//   • the template, the workbook, the variance workbook and the pack data need only the right to view; the upload needs the right to edit
//   • a file comes back as an .xlsx download that is never stored by a cache, with a safe name even for a study called  a/b:c
//   • the upload only READS: it returns the figures and saves nothing; every refusal has a plain message and a code
//   • exports read the SAVED documents: nothing is created or changed by taking a file out (not even the first-open documents for a viewer)
//   • a study of another company is never found
//   • none of these addresses is reachable without signing in, and a share link has no way to a file
//
//  📌 METHODOLOGY REFERENCE: ActualsTemplateRoundTrip (#87), StudyExportTables (#88)
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Models\Company;
use App\Models\FsStudy;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Mockery;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class AnalysisStudyExportControllerTest extends TestCase
{
    use ApSqliteScaffold;
    use FsGolden;

    private FsStudyService $svc;
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        $this->svc = new FsStudyService();
        Carbon::setTestNow('2026-12-02');
        $this->loadSampleSales(1);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    private function controller(int $company = 1): AnalysisStudyController
    {
        $access = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn((new Company())->forceFill(['id' => $company, 'name_en' => 'Delta', 'name_ar' => 'دلتا']));
        $access->shouldReceive('activeProducts')->andReturn(['cattle_ap']);

        return new AnalysisStudyController($access, $this->svc);
    }

    private function user(array $perms = ['view', 'edit']): object
    {
        return new class ($perms) {
            public bool $is_super_admin = false;
            public int $id = 7;
            public function __construct(private array $perms) {}
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return in_array(explode(' ', $p)[0], $this->perms, true) && str_ends_with($p, ' financial_studies'); }
        };
    }

    private function req(object $user, string $method = 'GET', array $query = [], array $files = []): Request
    {
        $r = Request::create('/x', $method, $query, [], $files);
        $r->setUserResolver(fn () => $user);

        return $r;
    }

    private function study(string $name = 'Bank study'): FsStudy
    {
        return $this->svc->create(1, 7, ['name' => $name]);
    }

    private function code(callable $f): int
    {
        try {
            $f();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return 404;
        }

        return 200;
    }

    /** the bytes of a streamed download */
    private function bytes($response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    private function sheet(string $bytes): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $f = tempnam(sys_get_temp_dir(), 'fsc') . '.xlsx';
        file_put_contents($f, $bytes);
        $this->tmp[] = $f;

        return IOFactory::load($f);
    }

    private function upload(array $setCells, string $name = 'filled.xlsx'): UploadedFile
    {
        $s = $this->study();
        $book = $this->sheet($this->bytes($this->controller()->varTemplate($this->req($this->user()), $s->id)));
        $ws = $book->getSheetByName('Data');
        foreach ($setCells as [$col, $row, $v]) {
            $ws->setCellValue([$col, $row], $v);
        }
        $f = tempnam(sys_get_temp_dir(), 'fsu') . '.xlsx';
        (new Xlsx($book))->save($f);
        $this->tmp[] = $f;

        return new UploadedFile($f, $name, null, null, true);
    }

    // ═══ the template ═════════════════════════════════════════════

    public function test_the_template_is_an_xlsx_download_and_a_viewer_may_take_it(): void
    {
        $s = $this->study();
        $r = $this->controller()->varTemplate($this->req($this->user(['view'])), $s->id);
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Vero_Template_Actual_Figures.xlsx', (string) $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $this->assertSame(['Data', 'Instructions'], $this->sheet($this->bytes($r))->getSheetNames());
    }

    public function test_the_template_holds_the_figures_saved_in_the_variance_document(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $c->varOpen($this->req($this->user()), $s->id);                       // builds plan and finance
        $this->svc->docSave($this->svc->find(1, $s->id), 'var', ['a2' => [json_encode(['t', 'tax']) => [$s->start_ym => 4321]]], null, 7);
        $rows = $this->sheet($this->bytes($c->varTemplate($this->req($this->user(['view'])), $s->id)))->getSheetByName('Data')->toArray(null, true, false, false);
        $hit = array_values(array_filter($rows, fn ($r) => $r[1] === 'Income tax'))[0];
        $this->assertContains(4321, array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, array_slice($hit, 4)));
    }

    // ═══ the upload ═══════════════════════════════════════════════

    public function test_an_upload_returns_the_figures_and_saves_nothing(): void
    {
        $file = $this->upload([[5, 2, 11]]);
        $s = FsStudy::first();
        $before = [$this->svc->docGet($this->svc->find(1, $s->id), 'var')];
        $r = $this->controller()->varUpload($this->req($this->user(), 'POST', [], ['file' => $file]), $s->id);
        $d = $r->getData(true);
        $this->assertSame(200, $r->getStatusCode());
        $this->assertTrue($d['ok']);
        $this->assertSame(1, $d['applied']);
        $this->assertSame('11', $d['cells'][0]['value']);
        $this->assertSame('h', $d['cells'][0]['path'][0]);
        $this->assertSame($before, [$this->svc->docGet($this->svc->find(1, $s->id), 'var')], 'nothing was saved: the page saves, with its version check');
    }

    public function test_the_upload_needs_the_right_to_edit(): void
    {
        $file = $this->upload([[5, 2, 11]]);
        $s = FsStudy::first();
        $this->assertSame(403, $this->code(fn () => $this->controller()->varUpload($this->req($this->user(['view']), 'POST', [], ['file' => $file]), $s->id)));
        $this->assertSame(403, $this->code(fn () => $this->controller()->varUpload($this->req($this->user([]), 'POST', [], ['file' => $file]), $s->id)));
    }

    public function test_every_refusal_has_a_plain_message_and_a_code(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $none = $c->varUpload($this->req($this->user()), $s->id);
        $this->assertSame(422, $none->getStatusCode());
        $this->assertSame('noFile', $none->getData(true)['code']);

        $f = tempnam(sys_get_temp_dir(), 'fsu') . '.txt';
        file_put_contents($f, 'hello');
        $this->tmp[] = $f;
        $bad = $c->varUpload($this->req($this->user(), 'POST', [], ['file' => new UploadedFile($f, 'notes.txt', null, null, true)]), $s->id);
        $this->assertSame(422, $bad->getStatusCode());
        $this->assertSame('unreadable', $bad->getData(true)['code']);

        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getActiveSheet()->setCellValue('A1', 'Hello');
        $g = tempnam(sys_get_temp_dir(), 'fsu') . '.xlsx';
        (new Xlsx($book))->save($g);
        $this->tmp[] = $g;
        $wrong = $c->varUpload($this->req($this->user(), 'POST', [], ['file' => new UploadedFile($g, 'other.xlsx', null, null, true)]), $s->id);
        $this->assertSame(422, $wrong->getStatusCode());
        $this->assertSame('notTemplate', $wrong->getData(true)['code']);
        $this->assertStringContainsString('Actual figures template', $wrong->getData(true)['message']);
    }

    public function test_an_upload_to_a_study_of_another_company_is_not_found(): void
    {
        $file = $this->upload([[5, 2, 11]]);
        $s = FsStudy::first();
        $this->assertSame(404, $this->code(fn () => $this->controller(2)->varUpload($this->req($this->user(), 'POST', [], ['file' => $file]), $s->id)));
    }

    // ═══ the workbook, the variance workbook, the pack ════════════

    public function test_the_workbook_is_a_download_in_the_language_asked_and_named_safely(): void
    {
        $s = $this->study('a/b:c *d*');
        $c = $this->controller();
        $r = $c->exportBook($this->req($this->user(['view']), 'GET', ['lang' => 'ar', 'sections' => ['key', 'stm']]), $s->id);
        $disp = (string) $r->headers->get('Content-Disposition');
        $this->assertStringContainsString('Vero_a_b_c _d__Workbook.xlsx', $disp);
        $this->assertStringNotContainsString('/', trim(explode('filename=', $disp)[1] ?? '', '"'));
        $book = $this->sheet($this->bytes($r));
        $this->assertCount(2, $book->getSheetNames());
        $this->assertTrue($book->getSheet(0)->getRightToLeft());
        $en = $this->sheet($this->bytes($c->exportBook($this->req($this->user(['view']), 'GET', ['lang' => 'klingon']), $s->id)));
        $this->assertCount(7, $en->getSheetNames());
        $this->assertFalse($en->getSheet(0)->getRightToLeft(), 'an unknown language is English');
    }

    public function test_taking_a_file_out_changes_nothing_in_the_study(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $this->bytes($c->exportBook($this->req($this->user(['view'])), $s->id));
        $this->bytes($c->varBook($this->req($this->user(['view'])), $s->id));
        $this->bytes($c->varTemplate($this->req($this->user(['view'])), $s->id));
        $c->packData($this->req($this->user(['view'])), $s->id);
        $row = $this->svc->find(1, $s->id);
        foreach (['plan', 'fin', 'var'] as $d) {
            $this->assertNull($this->svc->docGet($row, $d), "$d is not created by an export");
        }
    }

    public function test_the_variance_workbook_holds_only_the_variance_sheet(): void
    {
        $s = $this->study();
        $book = $this->sheet($this->bytes($this->controller()->varBook($this->req($this->user(['view'])), $s->id)));
        $this->assertSame(['Variance and meeting notes'], $book->getSheetNames());
    }

    public function test_the_pack_page_lists_the_seven_sections_in_both_languages(): void
    {
        $s = $this->study();
        $r = $this->controller()->pack($this->req($this->user(['view'])), $s->id);
        $ref = new \ReflectionProperty($r, 'props');
        $ref->setAccessible(true);
        $p = $ref->getValue($r);
        $this->assertSame($s->id, $p['study']['id']);
        $this->assertSame(['key', 'herd', 'feed', 'stm', 'scen', 'var', 'basis'], array_column($p['sections'], 'key'));
        $this->assertSame('Financial statements', $p['sections'][3]['en']);
        $this->assertSame('القوائم المالية', $p['sections'][3]['ar']);
        $this->assertSame(['create' => false, 'edit' => false, 'delete' => false], $p['can']);
    }

    public function test_the_pack_data_returns_the_sections_chosen_and_everything_when_none_is_chosen(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $two = $c->packData($this->req($this->user(['view']), 'GET', ['sections' => ['scen', 'bogus', 'key']]), $s->id)->getData(true);
        $this->assertSame(['key', 'scen'], array_column($two['sections'], 'key'));
        $all = $c->packData($this->req($this->user(['view'])), $s->id)->getData(true);
        $this->assertCount(7, $all['sections']);
        $none = $c->packData($this->req($this->user(['view']), 'GET', ['sections' => ['bogus']]), $s->id)->getData(true);
        $this->assertCount(7, $none['sections']);
        $ar = $c->packData($this->req($this->user(['view']), 'GET', ['lang' => 'ar', 'sections' => ['key']]), $s->id)->getData(true);
        $this->assertSame('الأرقام الرئيسية والسيناريو', $ar['sections'][0]['title']);
    }

    public function test_a_study_of_another_company_is_never_found_by_any_export(): void
    {
        $s = $this->study();
        $c = $this->controller(2);
        $u = $this->user(['view', 'edit']);
        foreach (['varTemplate', 'varBook', 'exportBook', 'pack', 'packData'] as $m) {
            $this->assertSame(404, $this->code(fn () => $c->$m($this->req($u), $s->id)), $m);
        }
    }

    public function test_without_the_right_to_view_nothing_is_given(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $u = $this->user([]);
        foreach (['varTemplate', 'varBook', 'exportBook', 'pack', 'packData'] as $m) {
            $this->assertSame(403, $this->code(fn () => $c->$m($this->req($u), $s->id)), $m);
        }
    }

    // ═══ the addresses ════════════════════════════════════════════

    public function test_every_export_address_needs_a_signed_in_user_and_a_share_link_has_none(): void
    {
        $names = ['ap.studies.var.template' => 'GET', 'ap.studies.var.upload' => 'POST', 'ap.studies.var.book' => 'GET', 'ap.studies.book' => 'GET', 'ap.studies.pack' => 'GET', 'ap.studies.pack.data' => 'GET'];
        foreach ($names as $n => $method) {
            $route = Route::getRoutes()->getByName($n);
            $this->assertNotNull($route, $n);
            $this->assertContains($method, $route->methods(), $n);
            $this->assertContains('auth', $route->gatherMiddleware(), "$n is behind sign-in");
        }
        foreach (Route::getRoutes() as $r) {
            if (str_starts_with((string) $r->getName(), 'shared.')) {
                $this->assertSame(['GET', 'HEAD'], $r->methods(), $r->getName());
                $this->assertStringNotContainsString('template', $r->uri());
                $this->assertStringNotContainsString('book', $r->uri());
                $this->assertStringNotContainsString('pack', $r->uri());
                $this->assertStringNotContainsString('upload', $r->uri());
            }
        }
    }
}
