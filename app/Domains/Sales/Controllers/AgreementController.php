<?php

namespace App\Domains\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ServiceAgreement;
use App\Infrastructure\Sales\EloquentServiceAgreementRepository;
use App\Application\Sales\GenerateAgreementUseCase;
use App\Application\Sales\SignAgreementUseCase;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Dompdf\Dompdf;
use Dompdf\Options;
use InvalidArgumentException;
use RuntimeException;

class AgreementController extends Controller
{
    private EloquentServiceAgreementRepository $agreementRepo;
    private GenerateAgreementUseCase $generateAgreementUseCase;
    private SignAgreementUseCase $signAgreementUseCase;

    public function __construct()
    {
        $this->agreementRepo = new EloquentServiceAgreementRepository();
        $this->generateAgreementUseCase = new GenerateAgreementUseCase($this->agreementRepo);
        $this->signAgreementUseCase = new SignAgreementUseCase($this->agreementRepo);
    }

    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => 'required|uuid',
            'customer_id' => 'required|uuid',
            'property_id' => 'required|uuid',
            'cadence' => 'required|string',
            'start_date' => 'required|date',
            'recurring_amount' => 'required|numeric',
        ]);

        $agreement = $this->generateAgreementUseCase->execute(
            tenantId: $data['tenant_id'],
            customerId: $data['customer_id'],
            propertyId: $data['property_id'],
            cadence: $data['cadence'],
            recurringAmount: (float)$data['recurring_amount'],
            startDate: $data['start_date']
        );

        $row = ServiceAgreement::find($agreement->id);
        return response()->json($row, 201);
    }

    public function sign(Request $request, $id): JsonResponse
    {
        $signatureData = $request->input('signature_data');
        $sigSvg = is_array($signatureData) ? ($signatureData['signatureSvg'] ?? $signatureData['data'] ?? json_encode($signatureData)) : (string)$signatureData;
        $name = is_array($signatureData) ? ($signatureData['name'] ?? null) : null;

        try {
            $result = $this->signAgreementUseCase->execute($id, $sigSvg, $name);

            // Generate PDF
            $options = new Options();
            $options->set('defaultFont', 'Helvetica');
            $dompdf = new Dompdf($options);
            $html = '<h1>Service Agreement</h1><p>ID: ' . $id . '</p><p>Signed by: ' . ($name ?? 'Unknown') . '</p>';
            $dompdf->loadHtml($html);
            $dompdf->render();
            $pdfContent = $dompdf->output();

            if (!Storage::exists('pdfs')) {
                Storage::makeDirectory('pdfs');
            }
            $pdfPath = 'pdfs/' . $id . '.pdf';
            Storage::put($pdfPath, $pdfContent);

            ServiceAgreement::where('id', $id)->update(['pdf_url' => $pdfPath]);

            return response()->json([
                'message' => 'Agreement signed and processed',
                'agreement_id' => $id,
                'contract_id' => $result['contractId'],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }
    }

    public function download($id)
    {
        $agreement = ServiceAgreement::findOrFail($id);
        if (!$agreement->pdf_url || !Storage::exists($agreement->pdf_url)) {
            return response()->json(['error' => 'PDF not found'], 404);
        }
        return Storage::download($agreement->pdf_url, "agreement_{$id}.pdf");
    }
}
