<?php

namespace Tests\Feature;

use App\Domains\Sales\Controllers\AgreementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/** AgreementController with the Sales use cases and EloquentServiceAgreementRepository. */
class AgreementControllerTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const CUSTOMER = '50000000-0000-4000-8000-000000000001';
    private const PROPERTY = '60000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->canonicalTables('service_agreements', 'service_contracts', 'jobs');
    }

    private function generate(): array
    {
        $response = (new AgreementController())->generate(Request::create('/api/v1/agreements', 'POST', [
            'tenant_id' => self::TENANT,
            'customer_id' => self::CUSTOMER,
            'property_id' => self::PROPERTY,
            'cadence' => 'quarterly',
            'start_date' => '2027-01-15',
            'recurring_amount' => 89.5,
        ]));
        $this->assertSame(201, $response->getStatusCode());
        return $response->getData(true);
    }

    public function test_generate_saves_a_draft_and_returns_it(): void
    {
        $agreement = $this->generate();
        $this->assertSame(['draft', 'quarterly', '89.50'], [$agreement['status'], $agreement['cadence'], $agreement['recurring_amount']]);
        $this->assertSame($agreement['id'], DB::table('service_agreements')->value('id'));

        $this->expectException(ValidationException::class);
        (new AgreementController())->generate(Request::create('/api/v1/agreements', 'POST', ['tenant_id' => 'nope']));
    }

    public function test_signing_creates_contract_job_and_pdf(): void
    {
        $id = $this->generate()['id'];
        $controller = new AgreementController();

        $signed = $controller->sign(Request::create("/api/v1/agreements/$id/sign", 'POST', [
            'signature_data' => ['signatureSvg' => '<svg/>', 'name' => 'Pat Lee'],
        ]), $id)->getData(true);
        $this->assertSame($id, $signed['agreement_id']);

        $contract = DB::table('service_contracts')->sole();
        $this->assertSame([$signed['contract_id'], self::TENANT, 'quarterly', 'active'], [$contract->id, $contract->tenant_id, $contract->cadence, $contract->status]);
        $job = DB::table('jobs')->sole();
        $this->assertSame([$contract->id, 'draft'], [$job->contract_id, $job->status]);

        $row = DB::table('service_agreements')->where('id', $id)->first();
        $this->assertSame(['signed', '<svg/>', $contract->id], [$row->status, $row->signature_svg, $row->contract_id]);
        $this->assertSame("pdfs/$id.pdf", $row->pdf_url);
        Storage::assertExists("pdfs/$id.pdf");

        $download = $controller->download($id);
        $this->assertSame(200, $download->getStatusCode());
        $this->assertStringContainsString("agreement_$id.pdf", $download->headers->get('content-disposition'));

        $again = $controller->sign(Request::create("/api/v1/agreements/$id/sign", 'POST', ['signature_data' => '<svg/>']), $id);
        $this->assertSame(409, $again->getStatusCode(), 'An agreement is signed once');
        $this->assertSame(1, DB::table('service_contracts')->count());
    }

    public function test_plain_string_signature_and_missing_agreement(): void
    {
        $id = $this->generate()['id'];
        $controller = new AgreementController();
        $controller->sign(Request::create('/', 'POST', ['signature_data' => '<svg id="s"/>']), $id);
        $this->assertSame('<svg id="s"/>', DB::table('service_agreements')->value('signature_svg'));

        $missing = $controller->sign(Request::create('/', 'POST', ['signature_data' => '<svg/>']), '70000000-0000-4000-8000-00000000dead');
        $this->assertSame(404, $missing->getStatusCode());
    }

    public function test_download_before_signing_is_404(): void
    {
        $id = $this->generate()['id'];
        $this->assertSame(404, (new AgreementController())->download($id)->getStatusCode());
    }
}
