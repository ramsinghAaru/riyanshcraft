<?php

namespace App\Services;

class CourierLabelPdfService
{
    /**
     * Render one or more shipping labels into a multi-page 4x6 (288x432 pt) PDF-1.4 document.
     * Every order automatically scales down proportionally so ALL items fit strictly on 1 single page.
     *
     * @param  array<int, array<string, mixed>>  $labels
     */
    public function renderLabelsPdf(array $labels): string
    {
        if (empty($labels)) {
            $labels = [[]];
        }

        $objects = [];
        $pageObjectIds = [];
        $nextId = 6;

        foreach ($labels as $label) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageObjectIds[] = $pageId;

            $stream = $this->buildLabelPageStream($label);
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 288 432] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
        }

        $kids = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageObjectIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = "<< /Type /Pages /Kids [{$kids}] /Count " . count($pageObjectIds) . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjs = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjs}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    protected function buildLabelPageStream(array $lbl): string
    {
        $items = array_values((array) ($lbl['items'] ?? []));
        if (empty($items)) {
            $items = [['sku' => 'ITEM', 'name' => 'Handcrafted Item', 'variant_label' => 'Standard', 'hsn_code' => '4420', 'quantity' => 1, 'unit_price' => 0, 'line_total' => 0]];
        }

        // Fixed inner width = 268pt (x: 10..278). Calculate total virtual vertical height so ALL products fit 1 page.
        $topBandH = 148.0;
        $prodHeaderH = 22.0;
        $prodRowH = 10.5;
        $prodBlockH = $prodHeaderH + (count($items) * $prodRowH) + 5.0;

        $invHeaderH = 66.0;
        $invRowH = 11.0;
        $invTotalsH = 38.0; // Other/Shipping + Total + Footer
        $invBlockH = $invHeaderH + (count($items) * $invRowH) + $invTotalsH;

        $virtualTotalH = $topBandH + $prodBlockH + $invBlockH;
        $maxInnerH = 412.0; // 432 - 20 (10pt top/bottom margin)
        $scale = $virtualTotalH > $maxInnerH ? max(0.32, $maxInnerH / $virtualTotalH) : 1.0;

        // Top-anchored coordinate mapping: virtual Y runs 0 (top) down to $virtualTotalH (bottom).
        // Transformed onto physical page centered horizontally at top margin (y = 422).
        $boxWidth = 268.0;
        $tx = (288.0 - ($boxWidth * $scale)) / 2.0 - (10.0 * $scale);
        $topY = 422.0;

        $ops = [];
        $ops[] = sprintf('q %.4f 0 0 %.4f %.3f %.3f cm', $scale, $scale, $tx, $topY - ($virtualTotalH * $scale));

        $yFromTop = fn (float $topOffset): float => $virtualTotalH - $topOffset;

        // Outer box covering full virtual height cleanly
        $ops[] = sprintf('0.9 w 0 0 0 RG 10 0 268 %.2f re S', $virtualTotalH);

        // === TOP BAND (0 .. $topBandH): 2 Columns divided at x=122 ===
        $topBottomY = $yFromTop($topBandH);
        $ops[] = sprintf('0.8 w 10 %.2f m 278 %.2f l S 122 %.2f m 122 %.2f l S', $topBottomY, $topBottomY, $topBottomY, $virtualTotalH);

        // Left Column Top: Customer Address (0 .. 84) + Return To (84 .. 148)
        $retDivY = $yFromTop(84.0);
        $ops[] = sprintf('0.6 w 10 %.2f m 122 %.2f l S', $retDivY, $retDivY);

        $to = $lbl['ship_to'] ?? [];
        $ops[] = $this->drawText('F2', 6.5, 14, $yFromTop(10), 'Customer Address');
        $ops[] = $this->drawText('F2', 8.0, 14, $yFromTop(20), $this->truncate((string) ($to['name'] ?? 'Customer'), 22));
        $addrLines = $this->wrapText(trim(($to['address_line_1'] ?? '') . (! empty($to['address_line_2']) ? ', ' . $to['address_line_2'] : '')), 26, 3);
        $ay = 30.0;
        foreach ($addrLines as $al) {
            $ops[] = $this->drawText('F1', 6.6, 14, $yFromTop($ay), $al);
            $ay += 8.5;
        }
        $cityPin = trim(($to['city'] ?? '') . ', ' . ($to['state'] ?? '') . ', ' . ($to['pincode'] ?? ''), ' ,');
        $ops[] = $this->drawText('F2', 6.6, 14, $yFromTop(62), $this->truncate($cityPin, 26));
        $ops[] = $this->drawText('F1', 6.5, 14, $yFromTop(72), 'Mob: ' . ($to['phone'] ?? ''));

        $from = $lbl['ship_from'] ?? [];
        $ops[] = $this->drawText('F2', 6.5, 14, $yFromTop(94), 'If undelivered, return to:');
        $ops[] = $this->drawText('F2', 7.2, 14, $yFromTop(104), $this->truncate((string) ($from['name'] ?? 'Riyansh Studio'), 24));
        $ops[] = $this->drawText('F1', 6.5, 14, $yFromTop(113), $this->truncate((string) ($from['address'] ?? ''), 26));
        $fromPin = trim(($from['city'] ?? '') . ', ' . ($from['state'] ?? '') . ', ' . ($from['pincode'] ?? ''), ' ,');
        $ops[] = $this->drawText('F1', 6.5, 14, $yFromTop(123), $this->truncate($fromPin, 26));
        $ops[] = $this->drawText('F1', 6.5, 14, $yFromTop(133), 'Ph: ' . ($from['phone'] ?? ''));

        // Right Column Top: Black Payment Banner (0..18) + Courier/Codes (18..96) + Barcode (96..148)
        $isCod = strtoupper((string) ($lbl['payment_mode'] ?? 'PREPAID')) === 'COD';
        $codVal = number_format((float) ($lbl['cod_amount'] ?? 0), 2, '.', '');
        $bannerText = $isCod ? "COD: Collect Rs. {$codVal}" : 'Prepaid: Do not collect cash';
        $ops[] = sprintf('0.07 0.09 0.15 rg 122 %.2f 156 18 re f 1 1 1 rg', $yFromTop(18));
        $ops[] = $this->drawText('F2', 8.0, 128, $yFromTop(12), $bannerText);
        $ops[] = '0 0 0 rg';

        $courierName = (string) ($lbl['courier_name'] ?? 'Riyansh Courier');
        $ops[] = $this->drawText('F2', 9.0, 127, $yFromTop(32), $this->truncate($courierName, 20));
        $ops[] = sprintf('0.07 0.09 0.15 rg 127 %.2f 34 11 re f 1 1 1 rg', $yFromTop(46));
        $ops[] = $this->drawText('F2', 6.5, 131, $yFromTop(43), 'Pickup');
        $ops[] = '0 0 0 rg';

        $destPin = (string) ($to['pincode'] ?? '------');
        $retPin = (string) ($from['pincode'] ?? '452001');
        $ops[] = $this->drawText('F1', 6.2, 127, $yFromTop(56), 'Destination PIN');
        $ops[] = $this->drawText('F2', 10.5, 127, $yFromTop(68), $destPin);
        $ops[] = $this->drawText('F1', 6.2, 127, $yFromTop(79), 'Return Code');
        $ops[] = $this->drawText('F2', 6.8, 127, $yFromTop(89), "{$retPin} | " . ($lbl['billable_weight_kg'] ?? '0.5') . 'kg');

        // Crisp 2D Matrix / QR grid box on right side (x=214..272, top 22..80)
        $qrSeed = ($lbl['awb_number'] ?: $lbl['sub_order_number'] ?? 'RIYANSH') . '|' . $destPin;
        $ops[] = $this->drawQrGrid($qrSeed, 214, $yFromTop(80), 58.0, 9);

        // AWB text + Barcode across right column bottom (96..148)
        $awb = trim((string) ($lbl['awb_number'] ?? ''));
        $subNo = trim((string) ($lbl['sub_order_number'] ?? 'ORDER'));
        $barcodeCode = $awb !== '' ? $awb : $subNo;
        $ops[] = $this->drawText('F2', 8.0, 146, $yFromTop(107), $awb !== '' ? $awb : $subNo);
        $ops[] = $this->drawBarcode($barcodeCode, 128, $yFromTop(143), 144, 30);

        // === PRODUCT DETAILS BAND ($topBandH .. $topBandH + $prodBlockH) ===
        $curTop = $topBandH;
        $ops[] = $this->drawText('F2', 7.5, 14, $yFromTop($curTop + 10), 'Product Details');
        $ops[] = $this->drawText('F2', 6.5, 14, $yFromTop($curTop + 20), 'SKU');
        $ops[] = $this->drawText('F2', 6.5, 108, $yFromTop($curTop + 20), 'Size / Var');
        $ops[] = $this->drawText('F2', 6.5, 160, $yFromTop($curTop + 20), 'Qty');
        $ops[] = $this->drawText('F2', 6.5, 184, $yFromTop($curTop + 20), 'Order No.');

        $ry = $curTop + $prodHeaderH + 7;
        foreach ($items as $it) {
            $ops[] = $this->drawText('F1', 6.4, 14, $yFromTop($ry), $this->truncate((string) ($it['sku'] ?? 'SKU'), 20));
            $ops[] = $this->drawText('F1', 6.4, 108, $yFromTop($ry), $this->truncate((string) ($it['variant_label'] ?? 'Standard'), 11));
            $ops[] = $this->drawText('F2', 6.4, 163, $yFromTop($ry), (string) ($it['quantity'] ?? 1));
            $ops[] = $this->drawText('F1', 6.2, 184, $yFromTop($ry), $this->truncate($subNo, 22));
            $ry += $prodRowH;
        }
        $curTop += $prodBlockH;
        $ops[] = sprintf('0.8 w 10 %.2f m 278 %.2f l S', $yFromTop($curTop), $yFromTop($curTop));

        // === COMMERCIAL INVOICE BAND ($curTop .. $virtualTotalH) ===
        $ops[] = $this->drawText('F2', 7.5, 62, $yFromTop($curTop + 10), 'BILL OF SUPPLY / COMMERCIAL INVOICE');
        $ops[] = $this->drawText('F1', 6.0, 208, $yFromTop($curTop + 10), 'Original For Recipient');
        $ops[] = sprintf('0.6 w 10 %.2f m 278 %.2f l S', $yFromTop($curTop + 14), $yFromTop($curTop + 14));

        // Bill To & Sold By row ($curTop+14 .. $curTop+54)
        $ops[] = sprintf('0.6 w 122 %.2f m 122 %.2f l S', $yFromTop($curTop + 54), $yFromTop($curTop + 14));
        $ops[] = $this->drawText('F2', 6.0, 14, $yFromTop($curTop + 22), 'BILL TO / SHIP TO');
        $ops[] = $this->drawText('F1', 5.8, 14, $yFromTop($curTop + 30), $this->truncate(($to['name'] ?? '') . ' - ' . ($to['address_line_1'] ?? ''), 28));
        $ops[] = $this->drawText('F1', 5.8, 14, $yFromTop($curTop + 38), $this->truncate($cityPin, 28));
        $ops[] = $this->drawText('F1', 5.8, 14, $yFromTop($curTop + 46), 'Place of Supply: ' . ($to['state'] ?? 'India'));

        $ops[] = $this->drawText('F2', 6.0, 126, $yFromTop($curTop + 22), 'Sold by: ' . $this->truncate((string) ($from['seller_name'] ?? $from['name'] ?? 'Seller'), 26));
        $ops[] = $this->drawText('F1', 5.8, 126, $yFromTop($curTop + 30), $this->truncate($fromLine = ($from['name'] ?? '') . ', ' . ($from['city'] ?? '') . ' ' . ($from['pincode'] ?? ''), 34));
        $gstTxt = ! empty($from['gstin']) ? 'GSTIN: ' . $from['gstin'] : 'Marketplace Seller';
        $ops[] = $this->drawText('F2', 5.8, 126, $yFromTop($curTop + 38), $this->truncate($gstTxt, 32));
        $ops[] = $this->drawText('F1', 5.6, 126, $yFromTop($curTop + 47), $this->truncate('Inv: ' . ($lbl['invoice_number'] ?? $subNo) . ' | Date: ' . ($lbl['order_date'] ?? ''), 34));

        // Invoice Table Header ($curTop+54 .. $curTop+66)
        $tblHdrY = $curTop + 54;
        $ops[] = sprintf('0.95 0.96 0.98 rg 11 %.2f 266 12 re f 0 0 0 rg', $yFromTop($tblHdrY + 12));
        $ops[] = sprintf('0.6 w 10 %.2f m 278 %.2f l S 10 %.2f m 278 %.2f l S', $yFromTop($tblHdrY), $yFromTop($tblHdrY), $yFromTop($tblHdrY + 12), $yFromTop($tblHdrY + 12));
        $ops[] = $this->drawText('F2', 6.2, 14, $yFromTop($tblHdrY + 9), 'Description (HSN)');
        $ops[] = $this->drawText('F2', 6.2, 156, $yFromTop($tblHdrY + 9), 'Qty');
        $ops[] = $this->drawText('F2', 6.2, 184, $yFromTop($tblHdrY + 9), 'Rate');
        $ops[] = $this->drawText('F2', 6.2, 232, $yFromTop($tblHdrY + 9), 'Total');

        // ALL Invoice Item Rows
        $iy = $tblHdrY + 20;
        foreach ($items as $it) {
            $desc = $this->truncate((string) ($it['name'] ?? 'Item') . ' [' . ($it['hsn_code'] ?? '4420') . ']', 34);
            $ops[] = $this->drawText('F1', 6.0, 14, $yFromTop($iy), $desc);
            $ops[] = $this->drawText('F1', 6.0, 159, $yFromTop($iy), (string) ($it['quantity'] ?? 1));
            $ops[] = $this->drawText('F1', 6.0, 184, $yFromTop($iy), 'Rs.' . number_format((float) ($it['unit_price'] ?? 0), 2, '.', ''));
            $ops[] = $this->drawText('F1', 6.0, 232, $yFromTop($iy), 'Rs.' . number_format((float) ($it['line_total'] ?? 0), 2, '.', ''));
            $iy += $invRowH;
        }

        // Totals + Shipping/Discount + Statutory Footer
        $shipAmt = number_format((float) ($lbl['shipping_amount'] ?? 0), 2, '.', '');
        $discAmt = number_format((float) ($lbl['discount_amount'] ?? 0), 2, '.', '');
        $grandAmt = number_format((float) ($lbl['grand_total'] ?? 0), 2, '.', '');

        $ops[] = sprintf('0.5 w 12 %.2f m 276 %.2f l S', $yFromTop($iy - 4), $yFromTop($iy - 4));
        $ops[] = $this->drawText('F1', 6.0, 14, $yFromTop($iy + 4), "Shipping: Rs.{$shipAmt}  |  Discount: Rs.{$discAmt}");
        $ops[] = $this->drawText('F2', 7.2, 14, $yFromTop($iy + 15), 'Grand Total (Incl. Taxes & Shipping)');
        $ops[] = $this->drawText('F2', 7.5, 224, $yFromTop($iy + 15), "Rs. {$grandAmt}");
        $ops[] = sprintf('0.5 w 12 %.2f m 276 %.2f l S', $yFromTop($iy + 20), $yFromTop($iy + 20));
        $ops[] = $this->drawText('F1', 5.2, 14, $yFromTop($iy + 28), 'Computer generated invoice. Subject to RIYANSH LIVING seller terms.');

        $ops[] = 'Q';

        return implode("\n", $ops);
    }

    protected function drawQrGrid(string $seed, float $leftX, float $bottomY, float $size, int $modules = 9): string
    {
        $cell = $size / $modules;
        $hash = sha1($seed);
        $rects = ['0 0 0 rg'];

        for ($r = 0; $r < $modules; $r++) {
            for ($c = 0; $c < $modules; $c++) {
                // Finder squares in 3 corners
                $inTL = $r < 3 && $c < 3;
                $inTR = $r < 3 && $c >= $modules - 3;
                $inBL = $r >= $modules - 3 && $c < 3;
                if ($inTL || $inTR || $inBL) {
                    $lr = $inBL ? $r - ($modules - 3) : $r;
                    $lc = $inTR ? $c - ($modules - 3) : $c;
                    $fill = ! ($lr === 1 && $lc === 1);
                } else {
                    $idx = ($r * $modules + $c) % strlen($hash);
                    $fill = (hexdec($hash[$idx]) % 2) === 0;
                }

                if ($fill) {
                    $rx = round($leftX + ($c * $cell), 2);
                    $ry = round($bottomY + (($modules - 1 - $r) * $cell), 2);
                    $cw = round($cell, 2);
                    $rects[] = "{$rx} {$ry} {$cw} {$cw} re f";
                }
            }
        }

        return implode("\n", $rects);
    }

    protected function drawBarcode(string $code, float $startX, float $bottomY, float $maxWidth, float $height): string
    {
        $text = trim($code) !== '' ? trim($code) : 'PENDING-AWB';
        $modules = [];
        foreach ([2, 1, 1, 2] as $idx => $w) {
            $modules[] = [$idx % 2 === 0, $w];
        }
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($text[$i]);
            $widths = [1 + ($c % 3), 1 + (($c >> 2) % 2), 1 + (($c >> 4) % 3), 1 + (($c >> 6) % 2)];
            foreach ($widths as $idx => $w) {
                $modules[] = [$idx % 2 === 0, $w];
                $modules[] = [false, 1];
            }
        }
        foreach ([2, 1, 2] as $idx => $w) {
            $modules[] = [$idx % 2 === 0, $w];
        }

        $totalUnits = array_sum(array_column($modules, 1));
        $unitWidth = $totalUnits > 0 ? min(1.8, $maxWidth / $totalUnits) : 1.0;

        $drawWidth = $totalUnits * $unitWidth;
        $x = $startX + max(0.0, ($maxWidth - $drawWidth) / 2);

        $rects = ['0 0 0 rg'];
        foreach ($modules as [$isBar, $units]) {
            $w = round($units * $unitWidth, 2);
            if ($isBar && $w > 0) {
                $rx = round($x, 2);
                $rects[] = "{$rx} {$bottomY} {$w} {$height} re f";
            }
            $x += $w;
        }

        return implode("\n", $rects);
    }

    protected function drawText(string $font, float $size, float $x, float $y, string $text): string
    {
        $escaped = $this->escapePdfText($text);
        return sprintf('BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET', $font, $size, $x, $y, $escaped);
    }

    protected function escapePdfText(string $text): string
    {
        $clean = str_replace('₹', 'Rs. ', $text);
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', $clean) ?? '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
    }

    protected function truncate(string $text, int $limit): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', str_replace('₹', 'Rs. ', $text)) ?? '');
        if (strlen($clean) <= $limit) {
            return $clean;
        }

        return substr($clean, 0, max(1, $limit - 3)) . '...';
    }

    /**
     * @return array<int, string>
     */
    protected function wrapText(string $text, int $lineLen, int $maxLines): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', str_replace('₹', 'Rs. ', $text)) ?? '');
        if ($clean === '') {
            return [''];
        }
        $lines = explode("\n", wordwrap($clean, $lineLen, "\n", true));
        if (count($lines) <= $maxLines) {
            return $lines;
        }
        $sliced = array_slice($lines, 0, $maxLines);
        $sliced[$maxLines - 1] = $this->truncate($sliced[$maxLines - 1] . '...', $lineLen);

        return $sliced;
    }
}
