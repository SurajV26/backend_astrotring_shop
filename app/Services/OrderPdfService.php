<?php

namespace App\Services;

use App\Models\Order;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class OrderPdfService
{
    public function filename(Order $order): string
    {
        $reference = Str::slug($order->invoice_number ?: (string) $order->order_number);
        return 'Invoice-'.strtoupper($reference ?: (string) $order->id).'.pdf';
    }

    public function download(Order $order, bool $inline = false): Response
    {
        $response = response($this->render($order), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $inline ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $this->filename($order)
        ));

        return $response;
    }

    public function render(Order $order): string
    {
        $order->loadMissing(['items', 'coupon', 'payment']);
        $pdf = Pdf::loadView('pdf.invoice', [
            'order' => $order,
            'invoiceLogo' => $this->embeddedImage('logo-dark.png'),
            'invoiceSignature' => $this->embeddedImage('signature.png'),
        ]);

        $pdf->setPaper('a4', 'portrait');

        $pdf->render();
        $dompdf = $pdf->getDomPDF();

        $canvas = $dompdf->getCanvas();

        // Draw footer ONLY on the final page.
        $canvas->page_script(
            function (
                $pageNumber,
                $pageCount,
                $canvas,
                $fontMetrics
            ) {
                if ($pageNumber !== $pageCount) {
                    return;
                }

                $pageWidth = $canvas->get_width();
                $pageHeight = $canvas->get_height();

                $font = $fontMetrics->getFont(
                    'DejaVu Sans',
                    'normal'
                );

                $fontSize = 8;
                $textColor = [0.38, 0.38, 0.38];
                $lineColor = [0.85, 0.85, 0.85];

                // Keep the footer inside the bottom margin reserved by @page.
                $lineY = $pageHeight - 66;

                $canvas->line(
                    30,
                    $lineY,
                    $pageWidth - 30,
                    $lineY,
                    $lineColor,
                    0.6
                );

                $lines = [
                    'Please note that this invoice is not a demand for payment.',
                    'Regd Office: Veltex Services Private Limited',
                    '711, Plot A09, ITL Tower, Netaji Subhash Place, Pitampura, Delhi 110034',
                    'Email: care@astrotring.shop',
                ];

                $y = $pageHeight - 53;

                foreach ($lines as $line) {
                    $textWidth = $fontMetrics->getTextWidth(
                        $line,
                        $font,
                        $fontSize
                    );

                    $x = max(
                        30,
                        ($pageWidth - $textWidth) / 2
                    );

                    $canvas->text(
                        $x,
                        $y,
                        $line,
                        $font,
                        $fontSize,
                        $textColor
                    );

                    $y += 11;
                }
            }
        );

        return $pdf->output();
    }

    private function embeddedImage(string $filename): ?string
    {
        $path = public_path('assets/images/'.$filename);
        $image = @file_get_contents($path);
        if ($image === false) {
            return null;
        }

        $type = @getimagesizefromstring($image)['mime'] ?? null;

        return in_array($type, ['image/png', 'image/jpeg'], true)
            ? 'data:'.$type.';base64,'.base64_encode($image)
            : null;
    }
}
