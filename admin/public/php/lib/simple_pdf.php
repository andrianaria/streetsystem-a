<?php

/**
 * Tiny single-file PDF generator (no external deps).
 * Supports:
 * - Single document with multiple pages
 * - Built-in Helvetica font
 * - Text drawing
 * - Simple rectangles/lines
 * - JPEG image XObject (DCTDecode)
 */
class SimplePDF
{
    private array $objects = [];
    private array $pages = [];
    private array $images = []; // key => ['obj' => n, 'w'=>, 'h'=>, 'name'=>]

    private int $currentPageObj = 0;
    private string $currentContent = '';

    // A4 in points
    public float $pageWidth = 595.28;
    public float $pageHeight = 841.89;

    public function __construct()
    {
    }

    private function newObj(string $body): int
    {
        $this->objects[] = $body;
        return count($this->objects); // 1-based index
    }

    private function escapeText(string $text): string
    {
        $text = str_replace("\\", "\\\\", $text);
        $text = str_replace("(", "\\(", $text);
        $text = str_replace(")", "\\)", $text);
        // strip control chars
        $text = preg_replace('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F]/', '', $text);
        return $text ?? '';
    }

    public function addPage(): void
    {
        if ($this->currentPageObj) {
            $this->closePage();
        }
        $this->currentContent = '';
        $this->currentPageObj = -1; // placeholder until closePage
    }

    private function closePage(): void
    {
        // content stream
        $stream = $this->currentContent;
        $contentObj = $this->newObj("<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream");

        // resources: font + images
        $xobjects = '';
        foreach ($this->images as $img) {
            $xobjects .= "/" . $img['name'] . " " . $img['obj'] . " 0 R ";
        }
        $resParts = [];
        $resParts[] = "/Font << /F1 " . $this->getFontObj() . " 0 R >>";
        if ($xobjects !== '') {
            $resParts[] = "/XObject << " . trim($xobjects) . " >>";
        }
        $resources = "<< " . implode(' ', $resParts) . " >>";

        $pageObj = $this->newObj("<< /Type /Page /Parent {PAGES} 0 R /MediaBox [0 0 " . $this->pageWidth . " " . $this->pageHeight . "] /Resources " . $resources . " /Contents " . $contentObj . " 0 R >>");
        $this->pages[] = $pageObj;
        $this->currentPageObj = 0;
        $this->currentContent = '';
    }

    private int $fontObj = 0;
    private function getFontObj(): int
    {
        if ($this->fontObj) return $this->fontObj;
        $this->fontObj = $this->newObj("<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>");
        return $this->fontObj;
    }

    public function setFillColor(float $r, float $g, float $b): void
    {
        $this->currentContent .= sprintf("%.3f %.3f %.3f rg\n", $r, $g, $b);
    }

    public function setStrokeColor(float $r, float $g, float $b): void
    {
        $this->currentContent .= sprintf("%.3f %.3f %.3f RG\n", $r, $g, $b);
    }

    public function setLineWidth(float $w): void
    {
        $this->currentContent .= sprintf("%.3f w\n", $w);
    }

    public function rect(float $x, float $y, float $w, float $h, bool $fill = false, bool $stroke = true): void
    {
        $ops = '';
        if ($fill && $stroke) $ops = "B";
        else if ($fill) $ops = "f";
        else if ($stroke) $ops = "S";
        $this->currentContent .= sprintf("%.2f %.2f %.2f %.2f re %s\n", $x, $y, $w, $h, $ops);
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->currentContent .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $x1, $y1, $x2, $y2);
    }

    public function text(float $x, float $y, string $text, float $size = 10): void
    {
        $t = $this->escapeText($text);
        $this->currentContent .= "BT /F1 " . sprintf("%.2f", $size) . " Tf " . sprintf("%.2f %.2f", $x, $y) . " Td (" . $t . ") Tj ET\n";
    }

    /**
     * Adds a JPEG image (binary) as XObject and draws it.
     * $x,$y are bottom-left in PDF coords.
     */
    public function imageJpeg(string $key, string $jpegBinary, int $wPx, int $hPx, float $x, float $y, float $wPt, float $hPt): void
    {
        if (!isset($this->images[$key])) {
            $name = "Im" . (count($this->images) + 1);
            $stream = $jpegBinary;
            $obj = $this->newObj("<< /Type /XObject /Subtype /Image /Width " . $wPx . " /Height " . $hPx . " /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream");
            $this->images[$key] = ['obj' => $obj, 'w' => $wPx, 'h' => $hPx, 'name' => $name];
        }
        $img = $this->images[$key];
        $this->currentContent .= "q " . sprintf("%.2f 0 0 %.2f %.2f %.2f cm", $wPt, $hPt, $x, $y) . " /" . $img['name'] . " Do Q\n";
    }

    public function output(): string
    {
        if ($this->currentPageObj) {
            $this->closePage();
        } else if (count($this->pages) === 0) {
            $this->addPage();
            $this->closePage();
        }

        // Pages object
        $kids = '';
        foreach ($this->pages as $p) $kids .= $p . " 0 R ";
        $pagesObj = $this->newObj("<< /Type /Pages /Kids [" . trim($kids) . "] /Count " . count($this->pages) . " >>");

        // Replace {PAGES} placeholder in page objects
        foreach ($this->pages as $pageObjNum) {
            $idx = $pageObjNum - 1;
            $this->objects[$idx] = str_replace("{PAGES}", (string)$pagesObj, $this->objects[$idx]);
        }

        // Catalog
        $catalogObj = $this->newObj("<< /Type /Catalog /Pages " . $pagesObj . " 0 R >>");

        $out = "%PDF-1.4\n";
        $offsets = [0];
        for ($i = 0; $i < count($this->objects); $i++) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $this->objects[$i] . "\nendobj\n";
        }

        $xrefPos = strlen($out);
        $out .= "xref\n0 " . (count($this->objects) + 1) . "\n";
        $out .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($this->objects); $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $out .= "trailer\n<< /Size " . (count($this->objects) + 1) . " /Root " . $catalogObj . " 0 R >>\n";
        $out .= "startxref\n" . $xrefPos . "\n%%EOF";
        return $out;
    }
}

