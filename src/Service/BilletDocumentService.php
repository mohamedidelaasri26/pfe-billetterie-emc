<?php

namespace App\Service;

use App\Entity\Billet;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Twig\Environment;

class BilletDocumentService
{
    public function __construct(
        private readonly Environment $twig,
    ) {
    }

    public function genererQrDataUri(Billet $billet): string
    {
        $payload = sprintf(
            'BILLET:%s|REP:%d|PLACE:%s',
            $billet->getCodeQr(),
            $billet->getRepresentation()?->getId() ?? 0,
            $billet->getPlace()?->getCode() ?? ''
        );

        $qrCode = new QrCode(
            data: $payload,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 200,
            margin: 6,
        );

        return (new PngWriter())->write($qrCode)->getDataUri();
    }

    public function genererPdf(Billet $billet): string
    {
        $html = $this->twig->render('billetterie/pdf.html.twig', [
            'billet' => $billet,
            'qrDataUri' => $this->genererQrDataUri($billet),
        ]);

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A5', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }
}
