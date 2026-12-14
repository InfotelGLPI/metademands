<?php

/**
 * -------------------------------------------------------------------------
 * metademands plugin for GLPI
 * Copyright (C) 2018-2026 by the metademands Development Team.
 *
 * https://github.com/InfotelGLPI/metademands
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of metademands.
 *
 * metademands is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * metademands is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with metademands. If not, see <http://www.gnu.org/licenses/>.
 * --------------------------------------------------------------------------
 */

namespace GlpiPlugin\Metademands;

use AllowDynamicProperties;
use CommonDBTM;
use DbUtils;
use Document;
use Document_Item;
use Dropdown;
use Glpi\RichText\RichText;
use GlpiPlugin\Metademands\Fields\Basket;
use GlpiPlugin\Metademands\Fields\Dropdown as FieldDropdown;
use GlpiPlugin\Metademands\Fields\Freetable;
use GlpiPlugin\Metademands\Fields\Number;
use GlpiPlugin\Metademands\Fields\Signature;
use Html;
use Location;
use Plugin;
use Session;
use Toolbox;
use GlpiPlugin\Orderfollowup\Metademand as OrderMetademand;
use GlpiPlugin\Orderfollowup\Freeinput;

use function Safe\file_put_contents;

// TCPDF is UTF-8 native: use the real euro codepoint, not the CP1252 byte chr(128).
if (!defined('EURO')) {
    define('EURO', "\u{20AC}");
}
/**
 * Class Pdf
 */
#[AllowDynamicProperties]
class MetademandPdf extends \TCPDF
{
    /* Constantes pour paramétrer certaines données. */
    public $line_height = 6;     // Hauteur d'une ligne simple.
    public $multiline_height = 6;     // Hauteur d'un textarea
    public $linebreak_height = 6;     // Hauteur d'une break.
    // NOTE: do NOT name this "bgcolor" — TCPDF already declares a protected $bgcolor
    // property (the current fill-color array) and overwrites it on every fill, which would
    // turn this string into an array and make SetBackgroundColor() fall through to white.
    public $default_bgcolor = 'grey';
    /** @var int|float width of the labels of the fields */
    public $label_width = 45;
    /** @var int|float width of the values of the fields */
    public $value_width = 45;
    /** @var int|float width of the fields taking the whole line (the printable width) */
    public $title_width = 190;
    public $pol_def = 'Helvetica'; // Police par défaut;
    public $title_size = 13;      // Taille du titre.
    public $subtitle_size = 12;      // Taille du titre de bloc.
    public $font_size = 10;      // Taille des champs.
    public $margin_top = 10;      // Marge du haut.
    public $margin_bottom = 10;      // Marge du bas.
    public $margin_left = 10;       // Marge de gauche et de droite accessoirement.
    public $big_width_cell = 210;     // Largeur d'une cellule qui prend toute la page.
    public $page_height = 297;
    public $header_height = 30;
    public $footer_height = 10;
    public $page_width;
    public $fields;
    public $title;
    public $subtitle;
    /** @var bool laid out as an order of the orderfollowup plugin (landscape, ID in the header) */
    public $is_order_layout = false;

    /**
     * MetademandPdf constructor.
     *
     * @param $title
     * @param $subtitle
     */
    public function __construct($title, $subtitle, $id)
    {
        parent::__construct('P', 'mm', 'A4', true, 'UTF-8');

        // TCPDF defaults (15 mm side margins, 27 mm top, ~1+ mm cell padding) differ from FPDF's
        // (10 mm margins). The layout below is hand-positioned for FPDF geometry, so we restore it:
        //  - 10 mm left/right margins  → MultiCell(page_width) no longer overflows the right margin;
        //  - top margin set below the header banner → after TCPDF re-homes the cursor to (lMargin,
        //    tMargin) once Header() has run (see TCPDF::setHeader), page content starts under the
        //    header instead of painting over it;
        //  - zero horizontal cell padding to keep the tight FPDF cell widths.
        $this->SetMargins($this->margin_left, $this->margin_top + $this->header_height, $this->margin_left);
        $this->SetHeaderMargin($this->margin_top);
        $this->SetAutoPageBreak(false);
        // FPDF's default cell margin is 1 mm horizontally; restore it so text isn't glued to the
        // cell borders. Vertical padding stays 0 so row heights keep matching $line_height.
        $this->setCellPaddings(1, 0, 1, 0);

        $this->title = $title;
        $this->subtitle = $subtitle;
        $this->id = $id;
        $this->page_width = $this->big_width_cell - ($this->margin_left * 2);
        $this->title_width = $this->page_width;
        $quarter = ($this->page_width / 4);
        $this->label_width = $quarter;
        $this->value_width = ($quarter * 3);

        //      $this->label_width = $quarter * 2;
        //      $this->value_width = $quarter * 2;
        // Set font size
        $this->SetFontSize($this->font_size);
        // Select our font family
        $this->SetFont('Helvetica', '');
    }

    /**
     * Fonctions permettant définir la couleur du texte
     */
    public function SetFontGrey()
    {
        $this->SetTextColor(205, 205, 205);
    }

    public function SetFontRed()
    {
        $this->SetTextColor(255, 0, 0);
    }

    public function SetFontBlue()
    {
        $this->SetTextColor(153, 204, 255);
    }

    public function SetFontDarkBlue()
    {
        $this->SetTextColor(0, 0, 255);
    }

    public function SetFontBlack()
    {
        $this->SetTextColor(0, 0, 0);
    }

    /**
     * @param $color
     */
    public function SetFontColor($color)
    {
        switch ($color) {
            case 'grey':
                $this->SetFontGrey();
                break;
            case 'red':
                $this->SetFontRed();
                break;
            case 'blue':
                $this->SetFontBlue();
                break;
            case 'darkblue':
                $this->SetFontDarkBlue();
                break;
            default:
                $this->SetFontBlack();
                break;
        }
    }

    /**
     * Fonctions permettant remplir la couleur d'une cellule
     */
    public function SetBackgroundGrey()
    {
        $this->SetFillColor(225, 225, 215);
    }

    public function SetBackgroundHardGrey()
    {
        $this->SetFillColor(192, 192, 192);
    }

    public function SetBackgroundBlue()
    {
        $this->SetFillColor(185, 218, 255);
    }

    public function SetBackgroundRed()
    {
        $this->SetFillColor(255, 0, 0);
    }

    public function SetBackgroundYellow()
    {
        $this->SetFillColor(255, 255, 204);
    }

    public function SetBackgroundWhite()
    {
        $this->SetFillColor(255, 255, 255);
    }

    /**
     * @param $color
     */
    public function SetBackgroundColor($color)
    {
        switch ($color) {
            case 'grey':
                $this->SetBackgroundGrey();
                break;
            case 'hardgrey':
                $this->SetBackgroundHardGrey();
                break;
            case 'red':
                $this->SetBackgroundRed();
                break;
            case 'blue':
                $this->SetBackgroundBlue();
                break;
            case 'yellow':
                $this->SetBackgroundYellow();
                break;
            default:
                $this->SetBackgroundWhite();
                break;
        }
    }

    /**
     * Vertical position past which nothing is drawn on the visible page.
     *
     * $page_height is the A4 *portrait* height, but drawPdf() switches the document to
     * landscape as soon as orderfollowup is active, and a landscape A4 is only 210 mm
     * high. Asking TCPDF for the height of the current page keeps this bottom correct
     * whatever the orientation; $page_height only remains as a fallback for the calls
     * made before the first AddPage().
     *
     * @return float
     */
    protected function getContentBottom()
    {
        $height = (float) $this->getPageHeight();
        if ($height <= 0) {
            $height = (float) $this->page_height;
        }

        return $height - $this->header_height;
    }

    /**
     * Width between the side margins of the current page, in mm: 190 in portrait, 277 in
     * landscape (the order layout, see drawPdf()). The width of a portrait page before the
     * first AddPage().
     *
     * @return float
     */
    protected function getContentWidth(): float
    {
        $width = (float) $this->getPageWidth();
        if ($width <= 0) {
            $width = (float) $this->big_width_cell;
        }

        return $width - ($this->margin_left * 2);
    }

    /**
     * The fields, the free tables included, as wide as the current page: in landscape (the
     * order layout) they stopped at the width of a portrait one. The labels take a quarter,
     * until setFields() fits them to the longest one.
     *
     * @return void
     */
    public function setContentWidths(): void
    {
        $this->page_width  = $this->getContentWidth();
        $this->title_width = $this->page_width;
        $this->label_width = $this->page_width / 4;
        $this->value_width = $this->page_width - $this->label_width;
    }

    /**
     * Start a new page when the next $height mm would not fit on the current one.
     *
     * Automatic page breaks are disabled (see drawPdf()), so anything drawn below the
     * page bottom is silently dropped instead of overflowing: every table has to break
     * explicitly. The orientation of the current page is kept, otherwise a landscape
     * document would continue in portrait.
     *
     * @param float $height Height about to be drawn, in mm
     *
     * @return bool True when a page has been added
     */
    protected function checkPageBreakFor($height)
    {
        if (($this->GetY() + $height) < $this->getContentBottom()) {
            return false;
        }

        $this->AddPage(!empty($this->CurOrientation) ? $this->CurOrientation : 'P');

        return true;
    }

    /**
     * An image file handed to TCPDF as its content ("@" prefix) rather than as a path: TCPDF 7
     * only reads files under an allowlist of directories (its own, the current one, the one of
     * the script, K_ALLOWED_PATHS), which the directory of the plugin is not part of on every
     * server ("Unable to read image file").
     *
     * @param string $path file of the image
     *
     * @return string|null null when the file cannot be read
     */
    private static function getImageData(string $path): ?string
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $content = file_get_contents($path);

        return ($content === false || $content === '') ? null : '@' . $content;
    }

    public function Header()
    {

        $this->SetXY($this->margin_left, $this->margin_top);

        $largeurCoteTitre = 35;
        // The width of the page being added: the order layout is in landscape
        $largeurCaseTitre = $this->getContentWidth() - ($largeurCoteTitre * 2);

        //Cellule contenant l'image
        // Absolute path from this file: the plugin directory of the GLPI configuration may be a
        // relative one ("./marketplace", resolved against the current directory)
        $image = dirname(__DIR__) . '/public/pics/login_logo_glpi.png';
        $target = 20;

        if (!$this->is_order_layout) {
            $this->CellTitleValue($largeurCoteTitre, 20, "", 'TBL', 'L', 'grey', 0, $this->font_size, 'black');
            $image_size = is_readable($image) ? getimagesize($image) : false;
            $image_data = self::getImageData($image);
            if ($image_size !== false && $image_data !== null) {
                [$width, $height] = $this->imageResize($image_size[0], $image_size[1], $target);
                $this->Image(
                    $image_data,
                    $this->margin_left + 5,
                    $this->margin_top + $height / 3,
                    $width,
                    $height,
                ); // x, y, w, h
            }
        } else {
            $this->CellTitleValue($largeurCoteTitre, 20, "ID : " . $this->id, 'TBL', 'C', 'grey', 0, $this->font_size, 'black');
        }

        //Cellule contenant le titre
        $title = str_replace("’", "'", $this->title);
        $subtitle = Toolbox::stripTags($this->subtitle);
        $this->SetX($this->margin_left + $largeurCoteTitre);
        $this->CellTitleValue($largeurCaseTitre, 5, '', 'TLR', 'C', '', 0, $this->font_size, 'black');
        $this->SetY($this->GetY() + 5);


        $this->SetX($this->margin_left + $largeurCoteTitre);

        $this->CellTitleValue($largeurCaseTitre, 5, $title, 'LR', 'C', '', 1, $this->title_size, 'black');
        $this->SetY($this->GetY() + 5);
        $this->SetX($this->margin_left + $largeurCoteTitre);
        $this->CellTitleValue($largeurCaseTitre, 10, $subtitle, 'BLR', 'C', '', 0, $this->font_size, 'black');
        $this->SetY($this->GetY() - 10);


        //Date
        $this->SetX($this->margin_left + $largeurCoteTitre + $largeurCaseTitre);
        $this->CellTitleValue($largeurCoteTitre, 5, '', 'TLR', 'C', 'grey', 0, $this->font_size, 'black');
        $this->SetY($this->GetY() + 5);
        $this->SetX($this->margin_left + $largeurCoteTitre + $largeurCaseTitre);

        $this->CellTitleValue($largeurCoteTitre, 5, __('Created on', 'metademands'), 'LR', 'C', 'grey', 0, $this->font_size, 'black');
        $this->SetY($this->GetY() + 5);
        $this->SetX($this->margin_left + $largeurCoteTitre + $largeurCaseTitre);
        $this->CellTitleValue($largeurCoteTitre, 10, Html::convDate(date('Y-m-d')), 'BLR', 'C', 'grey', 0, $this->font_size, 'black');
        $this->SetY($this->GetY() + 15);
    }


    /**
     * ImageResize
     *
     * @param int $width
     * @param int $height
     * @param int $target
     *
     * @return array
     */
    public function imageResize($width, $height, $target)
    {
        if ($width > $height) {
            $percentage = ($target / $width);
        } else {
            $percentage = ($target / $height);
        }

        $width = round($width * $percentage, 0, PHP_ROUND_HALF_UP);
        $height = round($height * $percentage, 0, PHP_ROUND_HALF_UP);

        return [$width, $height];
    }

    /**
     * Permet de dessiner une cellule.
     *
     * @param  $w
     * @param  $h
     * @param  $value
     * @param string $border
     * @param string $align
     * @param string $color
     * @param bool $bold
     * @param int $size
     * @param string $fontColor
     */
    public function CellTitleValue($w, $h, $value, $border = 'LRB', $align = 'L', $color = '', $bold = false, $size = 12, $fontColor = '')
    {
        if (empty($size)) {
            $size = $this->font_size;
        }
        $this->SetBackgroundColor($color);
        $this->SetFontNormal($fontColor, $bold, $size);
        $this->Cell($w, $h, $value, $border, 0, $align, true);
    }

    /**
     * Permet de dessiner une cellule multiligne.
     *
     * @param int $w
     * @param int $h
     * @param  $values
     * @param  $label
     * @param  $type
     * @param string $border
     * @param string $align
     * @param string $color
     * @param bool $bold
     * @param int $size
     * @param string $fontColor
     * @param string $link
     */
    public function MultiCellValue($w, $h, $type, $label, $values, $border = 'LRB', $align = 'C', $color = '', $bold = false, $size = 10, $fontColor = '', $link = '')
    {
        if (empty($size)) {
            $size = $this->font_size;
        }
        $y = $this->GetY();
        $x = $this->GetX();

        //Draw label
        $this->SetBackgroundColor($this->default_bgcolor);
        $this->SetFontNormal($fontColor, $bold, $size);
        //Calculate label
        //      $width = $this->GetStringWidth($label) + ($this->cMargin * 2);
        //      if ($width < $this->label_width) {
        $width = $this->label_width;
        //      }
        if ($type == 'linebreak') {
            $this->SetBackgroundColor($color);
            $this->MultiCell($this->title_width, $h, $label, $border, $align, true);
        } elseif ($type == 'title' || $type == 'title-block' || $type == 'textarea' || $type == 'signature' || $type == 'freetable') {
            $this->MultiCell($this->title_width, $h, $label, $border, $align, true);
        } else {
            $this->MultiCell($width, $h, $label, $border, $align, true);
            $this->SetXY($x + $width, $y);
        }

        if ($type != 'title' && $type != 'title-block' && $type != 'linebreak' && $type != 'freetable') {
            $this->SetBackgroundColor($color);
            $this->SetFontNormal($fontColor, $bold, $size);
            //Draw values
            if ($type == 'link') {
                $this->Cell($w, $h, $label, $border, 1, $align, true, $link);
            } elseif ($type == 'textarea') {
                $this->MultiCell($w, $h, $values, $border, $align, true);
            } elseif ($type == 'signature') {
                // An empty path means the value was rejected upstream; TCPDF raises on missing files.
                $data  = self::getImageData((string) $values);
                $image = $data === null ? '' : $this->Image($data, $x, $y + 8, 33.78);
                $this->MultiCell($w, $h + 10, $image, $border, $align, false);
            } else {
                $width_values = $w;
                //            if ($width != $this->label_width) {
                //               $width_values = $w - $width;
                //            }
                //fix php8 fpdf


                if (is_null($values)) {
                    $values = "";
                }
                $this->MultiCell($width_values, $h, $values, $border, $align, true);
            }
        }
    }

    public function BasicTable($header, $data, $color = '')
    {
        // Basket columns, built by Basket::displayFieldPDF: [Reference], Designation,
        // [Description], Quantity, [Unit], [Unit price (HT), Total (HT)]. The bracketed
        // ones follow the options of the basket field (with reference, with description,
        // with quantity, with unit price), so each column is identified by its title
        // rather than by its position.
        $header = array_values($header);
        $nb = count($header);
        $designation = __('Designation', 'metademands');
        $description = __('Description');
        $unit = __('Unit', 'orderfollowup');
        $unit_price = __('Unit price (HT)', 'orderfollowup');
        $total_label = __('Total (HT)', 'orderfollowup');
        $widths = [
            __('Reference', 'metademands') => 20,
            $designation => 80,
            $description => 80,
            __('Quantity', 'metademands') => 15,
            $unit => 30,
            $unit_price => 30,
            $total_label => 20,
        ]; // 275 with every column
        $w = array_map(static fn($title) => $widths[$title] ?? 20, $header);
        $total_index = array_search($total_label, $header, true);
        $has_price = $total_index !== false;

        $draw_header = function () use ($header, $w, $nb) {
            $this->SetBackgroundColor($this->default_bgcolor);
            for ($i = 0; $i < $nb; $i++) {
                $this->Cell($w[$i], 7, $header[$i], 1, 0, 'C', true);
            }
            $this->Ln();
        };

        // Automatic page breaks are disabled, so every row has to be checked: whatever
        // is drawn below the page bottom is silently dropped. The header (7 mm) and a
        // first row (6 mm) must fit together, otherwise the table starts on a new page.
        $this->checkPageBreakFor(13);
        $draw_header();

        // Color and font restoration
        $this->SetBackgroundColor($color);
        // Data
        $fill = false;
        $total = 0;
        foreach ($data as $row) {
            if ($this->checkPageBreakFor(6)) {
                $draw_header();
                $this->SetBackgroundColor($color);
            }
            for ($i = 0; $i < $nb; $i++) {
                $val = $row[$i] ?? '';
                $title = $header[$i];
                if (($title === $designation || $title === $description) && Toolbox::strlen($val) > 40) {
                    // Designation / Description: keep the cell on a single line.
                    $val = Toolbox::substr($val, 0, 40) . "...";
                } elseif ($title === $unit) {
                    $val = Toolbox::substr($val, 0, 20);
                }
                // Blank for an object without price (Basket::displayFieldPDF)
                if (($title === $unit_price || $title === $total_label) && $val !== '') {
                    $val = $val . " " . EURO;
                }
                $this->Cell($w[$i], 6, $val, 'LR', 0, 'L', $fill);
            }
            $this->Ln();
            $fill = !$fill;

            // A blank total would be a TypeError in the sum
            if ($has_price && ($row[$total_index] ?? '') !== '') {
                $total += $row[$total_index];
            }
        }
        // Closing line
        $this->Cell(array_sum($w), 0, '', 'T');
        $this->Ln();

        if ($has_price) {
            // Last thing drawn, right where the table is most likely to have reached the
            // bottom of the page: break for it so it is never the part that gets dropped.
            $this->checkPageBreakFor(6);

            // Blank up to the last two columns (60 + 20 mm): 195 mm with every column.
            $this->Cell(max(0, array_sum($w) - 80), 6, "", 0, 0, 'C', true);
            $grandtotal = __('Grand total (HT)', 'orderfollowup');
            $this->SetBackgroundColor($this->default_bgcolor);
            $this->Cell(60, 6, $grandtotal, 1, 0, 'C', true);
            $this->SetBackgroundColor($color);
            $this->Cell(20, 6, Html::formatNumber($total, false, 2) . " " . EURO, 1, 0, 'L', $fill);
        }
    }

    /**
     * Free table of the ticket PDF, as wide as the other fields (title_width).
     *
     * The columns are sized after their content and a text longer than its column wraps inside
     * its cell: evenly spread single-line cells used to run over the next column. The grand
     * totals of an orderfollowup metademand (Freetable::displayFieldPDF()) come under the table,
     * aligned on its last column, the total of each line.
     *
     * @param string[]              $header
     * @param array<int, string[]>  $data
     * @param string                $color  background of the cells
     * @param array<string, string> $totals label => formatted amount
     */
    public function BasicTableFreeTable($header, $data, $color = "", array $totals = [])
    {
        $header = array_values($header);
        $nb = count($header);
        if ($nb === 0) {
            return;
        }

        $width = (float) $this->title_width;
        // The last column holds the amounts when there are totals
        $amount_column = $totals !== [] ? $nb - 1 : -1;
        $w = $this->getFreeTableWidths($header, $data, $width, $amount_column, array_values($totals));

        $row_height = function (array $cells) use ($w, $nb): float {
            $lines = 1;
            for ($i = 0; $i < $nb; $i++) {
                $lines = max($lines, $this->getNumLines((string) ($cells[$i] ?? ''), $w[$i]));
            }
            return $lines * 5 + 1;
        };
        $draw_row = function (array $cells, float $height, bool $is_header) use ($w, $nb, $amount_column): void {
            for ($i = 0; $i < $nb; $i++) {
                $align = $is_header ? 'C' : ($i === $amount_column ? 'R' : 'L');
                $this->MultiCell($w[$i], $height, (string) ($cells[$i] ?? ''), 1, $align, $is_header, 0, null, null, true, 0, false, true, $height, 'M');
            }
            $this->Ln($height);
        };

        $header_height = $row_height($header);
        $draw_header = function () use ($header, $header_height, $draw_row, $color): void {
            $this->SetBackgroundColor($this->default_bgcolor);
            $draw_row($header, $header_height, true);
            $this->SetBackgroundColor($color);
        };

        // Automatic page breaks are disabled, so every row has to be checked: whatever is
        // drawn below the page bottom is silently dropped. The header and a first row must
        // fit together, otherwise the table starts on a new page.
        $first_row = $data !== [] ? $row_height(reset($data)) : 0;
        $this->checkPageBreakFor($header_height + $first_row);
        $draw_header();

        foreach ($data as $cells) {
            $height = $row_height($cells);
            if ($this->checkPageBreakFor($height)) {
                $draw_header();
            }
            $draw_row($cells, $height, false);
        }

        // Grand totals: the label over every column but the last one, the amount under the
        // totals of the lines
        $label_width = $width - ($amount_column >= 0 ? $w[$amount_column] : 0);
        foreach ($totals as $total_label => $amount) {
            $this->checkPageBreakFor(7);
            $this->SetBackgroundColor($this->default_bgcolor);
            $this->Cell($label_width, 7, $total_label, 1, 0, 'R', true);
            $this->SetBackgroundColor($color);
            $this->Cell($width - $label_width, 7, $amount, 1, 1, 'R', false);
        }
    }

    /**
     * Widths of the columns of a free table within $width: shared out after the length of
     * their content (title and cells, each capped at half the table so that one long text
     * wraps rather than starving the other columns), every column keeping at least the
     * longest word of its title and its numbers whole. The column of the amounts keeps its
     * title, its amounts and the grand totals under it on one line.
     *
     * @param string[]             $header
     * @param array<int, string[]> $data
     * @param int                  $amount_column index of the column of the amounts, -1 for none
     * @param string[]             $amounts       grand totals drawn under that column
     *
     * @return float[]
     */
    private function getFreeTableWidths(array $header, array $data, float $width, int $amount_column = -1, array $amounts = []): array
    {
        $nb = count($header);
        // Cell paddings (1 mm on each side) and some air
        $padding = 3;

        $natural = [];
        $minimal = [];
        for ($i = 0; $i < $nb; $i++) {
            $longest = $this->getTextWidth((string) $header[$i]);
            foreach ($data as $cells) {
                $longest = max($longest, $this->getTextWidth((string) ($cells[$i] ?? '')));
            }
            $natural[$i] = min($longest, $width / 2) + $padding;

            $word = 0.0;
            foreach (explode(' ', (string) $header[$i]) as $part) {
                $word = max($word, $this->getTextWidth($part));
            }
            // A number or an amount is not cut ("270.00 €" on two lines)
            foreach ($data as $cells) {
                $cell = trim((string) ($cells[$i] ?? ''));
                if (preg_match('/^[-+]?[\d\s\x{00A0}\x{202F}.,]+(€)?$/u', $cell) === 1) {
                    $word = max($word, $this->getTextWidth($cell));
                }
            }
            $minimal[$i] = min($word + $padding, $width / $nb);
        }
        if ($amount_column >= 0 && $amount_column < $nb) {
            $amount_width = $this->getTextWidth((string) $header[$amount_column]);
            foreach (array_merge(array_column($data, $amount_column), $amounts) as $amount) {
                $amount_width = max($amount_width, $this->getTextWidth((string) $amount));
            }
            $minimal[$amount_column] = min($amount_width, $width / 2) + $padding;
            $natural[$amount_column] = max($natural[$amount_column], $minimal[$amount_column]);
        }

        // Proportional share, then the columns below their minimum are raised to it, the
        // others giving up the difference in proportion of their surplus
        $sum = array_sum($natural);
        $w = array_map(static fn($value) => $value * $width / $sum, $natural);
        $deficit = 0;
        $surplus = 0;
        foreach ($w as $i => $value) {
            if ($value < $minimal[$i]) {
                $deficit += $minimal[$i] - $value;
                $w[$i] = $minimal[$i];
            } else {
                $surplus += $value - $minimal[$i];
            }
        }
        if ($deficit > 0 && $surplus > 0) {
            foreach ($w as $i => $value) {
                if ($value > $minimal[$i]) {
                    $w[$i] = $value - ($value - $minimal[$i]) * $deficit / $surplus;
                }
            }
        }

        return $w;
    }

    /**
     * Width of a text in the current font, in mm (GetStringWidth() returns the width of each
     * character instead when asked to)
     */
    private function getTextWidth(string $text): float
    {
        $width = $this->GetStringWidth($text);

        return is_array($width) ? array_sum($width) : $width;
    }

    /**
     * Table of the order lines kept by orderfollowup (Freeinput::displayFieldPDF(): one row per
     * line, column title => formatted value), drawn as the free table it comes from. The amounts
     * get their currency; the grand totals are summed from the stored lines, the formatted
     * amounts not being numbers (thousands separator), with the VAT rate of the configuration.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $lines order lines of the ticket (glpi_plugin_orderfollowup_freeinputs)
     *
     * @return array{string[], array<int, string[]>, array<string, string>}
     */
    private function getOrderLinesTable(array $items, array $lines): array
    {
        $header = array_map('strval', array_keys((array) reset($items)));
        $amounts = [__('Unit price (TTC)', 'orderfollowup'), __('Total (TTC)', 'orderfollowup')];

        $data = [];
        foreach ($items as $values) {
            $row = [];
            foreach ($values as $column => $value) {
                $value = (string) $value;
                $row[] = in_array($column, $amounts, true) && $value !== '' ? $value . " " . EURO : $value;
            }
            $data[] = $row;
        }

        $total = 0.0;
        foreach ($lines as $line) {
            $total += (float) $line['unit_price'] * (float) $line['quantity'];
        }

        return [$header, $data, Freetable::getGrandTotals($total)];
    }

    /**
     * Redéfinit une fonte
     *
     * @param  $color
     * @param  $bold
     * @param  $size
     */
    public function SetFontNormal($color, $bold, $size)
    {
        $this->SetFontColor($color);
        if ($bold) {
            $this->SetFont($this->pol_def, 'B', $size);
        } else {
            $this->SetFont($this->pol_def, '', $size);
        }
    }

    /**
     * @param      $form
     * @param      $fields
     * @param bool $with_basket
     */
    public function setFields($form, $field_forms, $metademands_id, $parent_tickets_id, $with_basket = false)
    {
        global $PLUGIN_HOOKS;

        $nb = count($field_forms);

        for ($i = 0; $i < $nb; $i++) {
            if ($with_basket == false) {
                $fields = $field_forms[$i]['fields'] ?? [];
            } else {
                $fields = $field_forms[$i]['basket'] ?? [];
            }

            $fielCount = 0;
            $rank = 1;

            $newForm = [];
            $widths = [];
            $fields['tickets_id'] = $parent_tickets_id;

            foreach ($form as $key => $elt) {
                if ($with_basket && $elt['is_basket'] == false) {
                    continue;
                }
                // The information of the form is not part of the request, nor its block
                if ($elt['type'] == 'forminformation') {
                    continue;
                }
                if (isset($fields[$key])
                    || $elt['type'] == 'title'
                    || $elt['type'] == 'title-block'
                    || $elt['type'] == 'upload'
                    || $elt['type'] == 'radio') {
                    $newForm[$fielCount] = $elt;
                    if ($rank != $elt['rank']) {
                        $newForm[$fielCount] = ['type' => 'linebreak',
                            'rank' => $elt['rank'],
                            'id' => 0];
                        $fielCount++;
                        $newForm[$fielCount] = $elt;
                    }
                    $rank = $elt['rank'];

                    $fielCount++;
                }

                if (!empty($elt['name'])) {
                    // Without $getarray, TCPDF 7 returns the total width as a float
                    $widths[] = (float) $this->GetStringWidth($elt['name']);
                }
            }
            if (count($widths) > 0) {
                // $max_width is the exact string width of the widest label. Add the horizontal
                // cell padding (2 x 1 mm) plus a small safety margin so the widest label never
                // wraps to a second line inside its own cell (MultiCell wraps on width overflow).
                $max_width = max($widths) + 4;
                $this->label_width = $max_width;
                $this->value_width = $this->page_width - $max_width;
            }

            $dbu = new DbUtils();

            if ($i > 0) {
                $this->MultiCellValue($this->title_width, $this->linebreak_height, 'linebreak', '', '', 'TB', 'C', '', 0, '', 'black');
            }

            foreach ($newForm as $key => $elt) {
                $meta = new Metademand();
                $meta->getFromDB($metademands_id);
                if ($meta->getField('hide_no_field') == 1) {
                    if ($elt['type'] == 'radio'
                        && isset($fields[$elt['id']])
                        && ($fields[$elt['id']] == ""
                            || (is_array($fields[$elt['id']])
                                && count($fields[$elt['id']]) == 0))
                    ) {
                        continue;
                    }
                    // 0 is the default value of a number, unless a mandatory number accepted it
                    if ($elt['type'] == 'number'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "0"
                        && !Number::isZeroAnswered((int) $elt['id'])) {
                        continue;
                    }
                    if ($elt['type'] == 'range'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "0") {
                        continue;
                    }
                    if ($elt['type'] == 'checkbox'
                        && isset($fields[$elt['id']])
                        && ($fields[$elt['id']] == "" || $fields[$elt['id']] == "0"
                            || (is_array($fields[$elt['id']])
                                && count($fields[$elt['id']]) == 0))
                    ) {
                        continue;
                    }
                    if ($elt['type'] == 'yesno'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] != "2") {
                        continue;
                    }
                    if ($elt['type'] == 'dropdown_meta'
                        && isset($fields[$elt['id']])
                        && ($fields[$elt['id']] == "" || $fields[$elt['id']] == "0")) {
                        continue;
                    }
                    if (in_array($elt['type'], ['informations', 'forminformation', 'contractinformation'])) {
                        continue;
                    }
                    if ($elt['type'] == 'number'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "") {
                        continue;
                    }
                    if ($elt['type'] == 'text'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "") {
                        continue;
                    }
                    if ($elt['type'] == 'textarea'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "") {
                        continue;
                    }
                    if ($elt['type'] == 'dropdown'
                        && isset($fields[$elt['id']])
                        && ($fields[$elt['id']] == "" || $fields[$elt['id']] == "0")) {
                        continue;
                    }
                    if ($elt['type'] == 'dropdown_object'
                        && isset($fields[$elt['id']])
                        && ($fields[$elt['id']] == "" || $fields[$elt['id']] == "0")) {
                        continue;
                    }
                    if ($elt['type'] == 'dropdown_multiple'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "") {
                        continue;
                    }
                    if ($elt['type'] == 'date'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "") {
                        continue;
                    }
                    if ($elt['type'] == 'datetime'
                        && isset($fields[$elt['id']])
                        && $fields[$elt['id']] == "") {
                        continue;
                    }
                }

                if ((isset($fields[$elt['id']])
                        && (!empty($fields[$elt['id']]) || $fields[$elt['id']] == "0"))
                    || $elt['type'] == 'title'
                    || $elt['type'] == 'title-block'
                    || $elt['type'] == 'upload'
                    || $elt['type'] == 'linebreak'
                    || $elt['type'] == 'radio') {
                    $this->checkPageBreakFor($this->line_height);

                    $label = "";
                    if (!empty($elt['name'])) {
                        if (empty($label = Field::displayField($elt['id'], 'name'))) {
                            $label = $elt['name'];
                        }
                        $label = str_replace("’", "'", $label);
                        if ($label != null) {
                        }
                    }
                    $allowed_customvalues_types = FieldCustomvalue::$allowed_customvalues_types;
                    $allowed_customvalues_items = FieldCustomvalue::$allowed_customvalues_items;
                    if (in_array($elt['type'], $allowed_customvalues_types)
                        || (isset($elt['item']) && in_array($elt['item'], $allowed_customvalues_items))
                    ) {
                        $field_custom = new FieldCustomvalue();
                        if ($customs = $field_custom->find(
                            ["plugin_metademands_fields_id" => $elt['id']],
                            "rank",
                        )) {
                            if (count($customs) > 0) {
                                $elt['custom_values'] = $customs;
                            }
                        }
                    }
                    switch ($elt['type']) {
                        case 'title':
                        case 'title-block':
                            // Draw line
                            $this->MultiCellValue($this->title_width, $this->line_height, $elt['type'], $label, '', 'LRBT', 'C', $this->default_bgcolor, 1, $this->subtitle_size, 'black');
                            break;

                        case 'linebreak':
                            // Draw line
                            $this->MultiCellValue($this->title_width, $this->linebreak_height, $elt['type'], '', '', 'TB', 'C', '', 0, '', 'black');
                            break;

                        case 'text':
                        case 'tel':
                        case 'email':
                        case 'url':
                        case 'number':
                        case 'range':
                            $value = $fields[$elt['id']];
                            if ($value != null) {
                                // Draw line
                                $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'textarea':
                            $value = $fields[$elt['id']];
                            $value = RichText::getTextFromHtml($value);

                            if ($value != null) {

                                // Draw line
                                $this->MultiCellValue($this->title_width, $this->multiline_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'link':
                            //                  $label = __('Link');
                            //                  $value = $fields[$elt['id']];
                            //                  if (strpos($value, 'http://') !== 0 && strpos($value, 'https://') !== 0) {
                            //                     $value = "http://" . $value;
                            //                  }
                            //                  $value = Toolbox::decodeFromUtf8(Toolbox::stripslashes_deep($value));
                            //                  // Draw line
                            //                  $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, '', $value, 'LRBT', 'L', '', 0, '', 'black');
                            break;

                        case 'upload':
                            if ($with_basket == false) {
                                if (isset($fields['_filename'])) {
                                    $values = $fields['_filename'];
                                    $prefixes = $fields['_prefix_filename'];
                                    $value = [];
                                    foreach ($values as $k => $v) {
                                        $name = $values[$k];
                                        $prefix = $prefixes[$k];
                                        $valid_name = str_replace($prefix, "", $name);
                                        $value[] = $valid_name;
                                    }
                                    $value = implode(', ', $value);
                                    if ($value != null) {

                                        // Draw line
                                        $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                    }
                                }
                            } else {
                                $value = [];
                                if (!empty($fields[$elt['id']])) {
                                    $files = json_decode($fields[$elt['id']], 1);
                                    foreach ($files as $file) {
                                        $name = $file['_filename'];
                                        $prefix = $file['_prefix_filename'];
                                        $valid_name = str_replace($prefix, "", $name);
                                        $value[] = $valid_name;
                                    }
                                }
                                $value = implode(', ', $value);
                                if ($value != null) {

                                    // Draw line
                                    $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                }
                            }
                            break;

                        case 'dropdown':
                        case 'dropdown_ldap':
                        case 'dropdown_object':
                        case 'dropdown_meta':
                            $value = " ";
                            switch ($elt['item']) {
                                case 'User':
                                    $information = ['full_name'];
                                    if (isset($elt['informations_to_display'])) {
                                        $information = json_decode($elt['informations_to_display']);
                                        $information = empty($information) ? ['full_name'] : $information;
                                    }
                                    $item = new $elt["item"]();
                                    $dataItems = "";
                                    if ($item->getFromDB($fields[$elt['id']])) {
                                        if (in_array('full_name', $information)) {
                                            $dataItems .= " " . $elt["item"]::getFriendlyNameById($fields[$elt['id']]) . " ";
                                        }
                                        if (in_array('realname', $information)) {
                                            $dataItems .= " " . $item->fields["realname"] . " ";
                                        }
                                        if (in_array('firstname', $information)) {
                                            $dataItems .= " " . $item->fields["firstname"] . " ";
                                        }
                                        if (in_array('name', $information)) {
                                            $dataItems .= " " . $item->fields["name"] . " ";
                                        }
                                        if (in_array('email', $information)) {
                                            $dataItems .= " " . $item->getDefaultEmail() . " ";
                                        }
                                    }
                                    if (empty($dataItems)) {
                                        $value = getUserName($fields[$elt['id']], 0, true);
                                    } else {
                                        $value = $dataItems;
                                    }

                                    break;
                                case Location::class:
                                    $value = \Dropdown::getDropdownName($dbu->getTableForItemType($elt['item']), $fields[$elt['id']]);
                                    $value = ($value == '&nbsp;') ? ' ' : Toolbox::stripTags($value);
                                    // Address lines of the location card option, one per line
                                    $address_lines = FieldDropdown::getLocationContentLines(
                                        array_merge($elt, ['value' => $fields[$elt['id']] ?? 0]),
                                    );
                                    if ($address_lines !== []) {
                                        $value .= "\n" . implode("\n", $address_lines);
                                    }
                                    break;
                                case 'ITILCategory_Metademands':
                                    $value = \Dropdown::getDropdownName($dbu->getTableForItemType('ITILCategory'), $fields[$elt['id']]);
                                    $value = ($value == '&nbsp;') ? ' ' : Toolbox::stripTags($value);
                                    break;
                                case 'mydevices':
                                    $dbu = new DbUtils();
                                    $splitter = explode("_", $fields[$elt['id']]);
                                    if (count($splitter) == 2) {
                                        $itemtype = $splitter[0];
                                        $items_id = $splitter[1];
                                    }
                                    if (isset($itemtype) && isset($items_id)) {
                                        $value = Dropdown::getDropdownName(
                                            $dbu->getTableForItemType($itemtype),
                                            $items_id,
                                        );
                                    }
                                    break;
                                case 'urgency':
                                    $value = \Ticket::getUrgencyName($fields[$elt['id']]);
                                    break;
                                case 'impact':
                                    $value = \Ticket::getImpactName($fields[$elt['id']]);
                                    break;
                                case 'priority':
                                    $value = \Ticket::getPriorityName($fields[$elt['id']]);
                                    break;
                                case 'other':
                                    if (!empty($elt['custom_values']) && isset($elt['custom_values'])) {
                                        $custom_values = [];
                                        foreach ($elt['custom_values'] as $key => $val) {
                                            $custom_values[$val['id']] = $val['name'];
                                        }
                                        $value = ($fields[$elt['id']] != 0) ? $custom_values[$fields[$elt['id']]] : ' ';
                                    }
                                    break;
                                    //others
                                default:
                                    $value = \Dropdown::getDropdownName($dbu->getTableForItemType($elt['item']), $fields[$elt['id']]);
                                    $value = ($value == '&nbsp;') ? ' ' : Toolbox::stripTags($value);
                                    break;
                            }
                            if ($value != null) {
                                // Draw line
                                $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'yesno':
                            $value = __('No');
                            if ($fields[$elt['id']] == 2) {
                                $value = __('Yes');
                            }

                            if ($value != null) {

                                // Draw line
                                $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'dropdown_multiple':
                            $value = " ";

                            if (!empty($elt['custom_values']) && $elt['item'] != 'User') {
                                $custom_values = [];
                                foreach ($elt['custom_values'] as $key => $val) {
                                    $custom_values[$val['id']] = $val['name'];
                                }
                                $values = $fields[$elt['id']];
                                $parseValue = [];
                                if (!empty($values) && !is_array($values)) {
                                    $values = json_decode($values);
                                }
                                if (is_array($values) && count($values)) {
                                    foreach ($values as $k => $v) {
                                        if (isset($custom_values[$v])) {
                                            array_push($parseValue, $custom_values[$v]);
                                        }
                                    }
                                }
                                $value = implode(', ', $parseValue);

                                if ($value != null) {

                                    // Draw line
                                    $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                }
                            } elseif ($elt['item'] == 'User') {
                                $values = $fields[$elt['id']];
                                $parseValue = [];
                                if (!empty($values) && !is_array($values)) {
                                    $values = json_decode($values);
                                }

                                $information = ['full_name'];
                                if (isset($elt['informations_to_display'])) {
                                    $information = json_decode($elt['informations_to_display']);
                                    $information = empty($information) ? ['full_name'] : $information;
                                }
                                $item = new $elt["item"]();
                                foreach ($values as $k => $v) {
                                    $dataItems = "";
                                    if ($item->getFromDB($v)) {
                                        if (in_array('full_name', $information)) {
                                            $dataItems .= " " . $elt["item"]::getFriendlyNameById($v) . " ";
                                        }
                                        if (in_array('realname', $information)) {
                                            $dataItems .= " " . $item->fields["realname"] . " ";
                                        }
                                        if (in_array('firstname', $information)) {
                                            $dataItems .= " " . $item->fields["firstname"] . " ";
                                        }
                                        if (in_array('name', $information)) {
                                            $dataItems .= " " . $item->fields["name"] . " ";
                                        }
                                        if (in_array('email', $information)) {
                                            $dataItems .= " " . $item->getDefaultEmail() . " ";
                                        }
                                        if (!empty($dataItems)) {
                                            $dataItems .= PHP_EOL;
                                        }
                                    }
                                    //                              array_push($parseValue, $custom_values[$v]);
                                    if (!empty($dataItems)) {
                                        array_push($parseValue, $dataItems);
                                    }
                                }
                                $value = implode("", $parseValue);

                                if ($value != null) {

                                    // Draw line
                                    $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                }
                            }
                            break;

                        case 'checkbox':
                            $value = " ";
                            if (!empty($elt['custom_values'])) {
                                $custom_values = [];
                                foreach ($elt['custom_values'] as $key => $val) {
                                    $custom_values[$val['id']] = $val['name'];
                                }
                                $values = FieldParameter::_unserialize($fields[$elt['id']]);
                                $custom_checkbox = [];

                                foreach ($custom_values as $k => $v) {
                                    $checked = isset($values[$k]) ? 1 : 0;
                                    if ($checked) {
                                        $custom_checkbox[] = $v;
                                    }
                                }
                                $value = implode(', ', $custom_checkbox);

                                if ($value != null) {

                                    // Draw line
                                    $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                }
                            }
                            break;

                        case 'radio':
                            $value = " ";
                            if (!empty($elt['custom_values'])) {
                                $custom_values = [];
                                foreach ($elt['custom_values'] as $key => $val) {
                                    $custom_values[$val['id']] = $val['name'];
                                }
                                if (isset($fields[$elt['id']]) && $fields[$elt['id']] != null) {
                                    $values = FieldParameter::_unserialize($fields[$elt['id']]);
                                    foreach ($custom_values as $k => $v) {
                                        if ($values == $k) {
                                            $value = $custom_values[$k];
                                        }
                                    }
                                }

                                if ($value != null && isset($fields[$elt['id']]) && $fields[$elt['id']] != null) {
                                    // Draw line
                                    $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                }
                            }
                            break;

                        case 'date':
                            $value = Html::convDate($fields[$elt['id']]);

                            if ($value != null) {

                                // Draw line
                                $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'time':
                            $value = $fields[$elt['id']];

                            if ($value != null) {

                                // Draw line
                                $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'datetime':
                            $value = Html::convDateTime($fields[$elt['id']]);

                            if ($value != null) {

                                // Draw line
                                $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'date_interval':
                            $value = Html::convDate($fields[$elt['id']]);
                            $value2 = Html::convDate($fields[$elt['id'] . "-2"]);

                            if ($value != null) {
                            }
                            if ($value2 != null) {
                            }
                            if (!empty($elt['label2'])) {
                                //                        $label2 = Html::resume_name(Toolbox::decodeFromUtf8(Toolbox::stripslashes_deep($elt['label2'])), 30);
                                if (empty($label2 = Field::displayField($elt['id'], 'label2'))) {
                                    $label2 = $elt['label2'];
                                }
                                $label2 = str_replace("’", "'", $label2);
                                if ($label2 != null) {
                                }

                                $label2 = RichText::getTextFromHtml($label2);
                            }
                            // Draw line
                            $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label2, $value2, 'LRBT', 'L', '', 0, '', 'black');
                            break;

                        case 'datetime_interval':
                            $value = Html::convDateTime($fields[$elt['id']]);
                            $value2 = Html::convDateTime($fields[$elt['id'] . "-2"]);

                            if ($value != null) {
                            }
                            if ($value2 != null) {
                            }
                            if (!empty($elt['label2'])) {
                                //                        $label2 = Html::resume_name(Toolbox::decodeFromUtf8(Toolbox::stripslashes_deep($elt['label2'])), 30);
                                if (empty($label2 = Field::displayField($elt['id'], 'label2'))) {
                                    $label2 = $elt['label2'];
                                }
                                $label2 = str_replace("’", "'", $label2);
                                if ($label2 != null) {
                                }

                                $label2 = RichText::getTextFromHtml($label2);
                            }
                            // Draw line
                            $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label2, $value2, 'LRBT', 'L', '', 0, '', 'black');
                            break;
                        case 'basket':
                            if (Plugin::isPluginActive('orderfollowup')) {
                                $ordermaterialmeta = new OrderMetademand();
                                if ($ordermaterialmeta->getFromDBByCrit(['plugin_metademands_metademands_id' => $elt['plugin_metademands_metademands_id']])) {
                                    $items = Basket::displayFieldPDF($elt, $fields, $label);
                                    if (count($items)) {
                                        foreach ($items as $id => $values) {
                                            foreach ($values as $label => $value) {
                                                $header[$id][] = $label;
                                                $data[$id][] = $value;
                                            }
                                        }
                                        $header = end($header);
                                        $this->BasicTable($header, $data);
                                    }
                                } else {
                                    $value = Basket::displayFieldPDF($elt, $fields, $label);
                                    $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                }
                            } else {
                                $value = Basket::displayFieldPDF($elt, $fields, $label);
                                $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            }
                            break;

                        case 'signature':
                            // Defence in depth: the stored path is filtered on submission by
                            // Signature::sanitizeSubmittedValue(), but this concatenation feeds
                            // TCPDF::Image(), which reads the file from disk. A legacy row holding
                            // a crafted path must not be able to pull an image from outside
                            // GLPI_PICTURE_DIR into the generated PDF.
                            $signature_path = Signature::sanitizeSubmittedValue($fields[$elt['id']] ?? '');
                            $value          = $signature_path === '' ? '' : GLPI_PICTURE_DIR . '/' . $signature_path;
                            $this->MultiCellValue($this->title_width, $this->multiline_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                            break;

                        case 'freetable':
                            $rendered = false;
                            if (Plugin::isPluginActive('orderfollowup')) {
                                $ordermaterialmeta = new OrderMetademand();
                                if ($ordermaterialmeta->getFromDBByCrit(['plugin_metademands_metademands_id' => $elt['plugin_metademands_metademands_id']])) {
                                    $items = Freeinput::displayFieldPDF($elt, $fields, $label);
                                    if (count($items)) {
                                        // The order lines kept by orderfollowup once the ticket is
                                        // created: same table as the submitted lines below
                                        $freeinput = getItemForItemtype(Freeinput::class);
                                        [$header, $data, $totals] = $this->getOrderLinesTable(
                                            $items,
                                            $freeinput instanceof CommonDBTM
                                                ? $freeinput->find(['tickets_id' => (int) ($fields['tickets_id'] ?? 0)])
                                                : [],
                                        );
                                        $this->MultiCellValue($this->title_width, $this->multiline_height, $elt['type'], $label, "", 'LRBT', 'L', '', false, $this->font_size, 'black');
                                        $this->BasicTableFreeTable($header, $data, '', $totals);
                                        $rendered = true;
                                    }
                                }
                            }
                            // Fallback: render the free table directly from the submitted
                            // values. This covers orderfollowup being inactive, the field not
                            // being a purchase order, and — most importantly — ticket-creation
                            // time, when the freeinputs table has no rows yet so the branch
                            // above renders nothing.
                            if (!$rendered) {
                                // displayFieldPDF returns the column titles and the data rows
                                // already aligned, so the PDF header no longer depends on the
                                // submitted values (an empty cell used to drop column titles).
                                $result = Freetable::displayFieldPDF($elt, $fields, $label);
                                $header = $result['header'] ?? [];
                                $data   = $result['rows'] ?? [];

                                if (count($header) && count($data)) {
                                    $this->MultiCellValue($this->title_width, $this->multiline_height, $elt['type'], $label, "", 'LRBT', 'L', '', 0, '', 'black');
                                    // With the grand totals of an orderfollowup metademand,
                                    // as in the ticket content
                                    $this->BasicTableFreeTable($header, $data, '', $result['totals'] ?? []);
                                }
                            }

                            break;
                        default:
                            if (isset($PLUGIN_HOOKS['metademands'])) {
                                foreach ($PLUGIN_HOOKS['metademands'] as $plug => $method) {
                                    $value = self::displayPluginFieldPDF($plug, $elt, $fields, $label);
                                    $this->MultiCellValue($this->value_width, $this->line_height, $elt['type'], $label, $value, 'LRBT', 'L', '', 0, '', 'black');
                                }
                            }
                            break;
                    }
                }
            }
        }
    }


    /**
     * Load fields from plugins
     *
     * @param $plug
     */
    public static function displayPluginFieldPDF($plug, $elt, $fields, $label)
    {
        global $PLUGIN_HOOKS;

        $dbu = new DbUtils();
        if (isset($PLUGIN_HOOKS['metademands'][$plug])) {
            $pluginclasses = $PLUGIN_HOOKS['metademands'][$plug];

            foreach ($pluginclasses as $pluginclass) {
                if (!class_exists($pluginclass)) {
                    continue;
                }
                $form[$pluginclass] = [];
                $item = $dbu->getItemForItemtype($pluginclass);
                if ($item && is_callable([$item, 'displayFieldPDF'])) {
                    return $item->displayFieldPDF($elt, $fields, $label);
                }
            }
        }
    }

    /**
     *
     */
    public function Footer()
    {
        $this->SetY($this->getContentBottom() - $this->margin_top);
    }

    /**
     * @param $form
     * @param $fields
     */
    public function drawPdf($form, $fields, $metademands_id, $parent_tickets_id, $with_basket = false)
    {
        // TCPDF manages the total-page-count alias ({nb}) automatically — no AliasNbPages() call needed.
        // The order layout for a metademand of the orderfollowup plugin only, not for every
        // metademand as soon as the plugin is active; read by Header() on each page
        $this->is_order_layout = Freetable::usesOrderfollowup((int) $metademands_id);
        if ($this->is_order_layout) {
            $this->AddPage("L");
        } else {
            $this->AddPage("P");
        }
        $this->setContentWidths();

        $this->SetAutoPageBreak(false);
        $this->setFields($form, $fields, $metademands_id, $parent_tickets_id, $with_basket);
    }

    /**
     * @param $string
     *
     * @return string
     */
    /**
     * @param $string
     *
     * @return string
     */
    public static function cleanTitle($string)
    {
        $string = str_replace(['[\', \']'], '', $string);
        $string = preg_replace('/\[.*\]/U', '', $string);
        $string = preg_replace('/&(amp;)?#?[a-z0-9]+;/i', '-', $string);
        $string = htmlentities($string, ENT_COMPAT, 'utf-8');
        $string = preg_replace('#&([A-za-z])(?:acute|cedil|circ|grave|orn|ring|slash|th|tilde|uml);#', '\1', $string);
        $string = preg_replace('#&([A-za-z]{2})(?:lig);#', '\1', $string); // pour les ligatures e.g. '&oelig;'
        $string = preg_replace('#&[^;]+;#', '', $string); // supprime les autres caractères
        $string = preg_replace(['/[^a-z0-9]/i', '/[-]+/'], '-', $string);
        return strtolower(trim($string, '-'));
    }

    /**
     * @param $name
     * @param $tickets_id
     * @param $entities_id
     *
     * @return \Document_Item
     */
    public function addDocument($name, $itemtype, $items_id, $entities_id)
    {
        //Construction du chemin du fichier
        //      $filename = "metademand_" . $idTicket . ".pdf";
        $filename = $name . ".pdf";
        // Staged under a name of its own: the name of the entity and of the form was shared by
        // the submissions of the same form, which could swap their PDFs. The core strips the
        // prefix from the name of the document (Document::moveUploadedDocument()).
        $prefix = str_replace('.', '', uniqid('', true));
        // TCPDF >= 7 expects a directory for the "F" destination: get the document as a
        // string and write it at the expected path, whatever the TCPDF version.
        file_put_contents(GLPI_DOC_DIR . "/_uploads/" . $prefix . $filename, $this->Output($filename, 'S'));

        //Création du document
        $doc = new Document();
        //Construction des données
        $input = [];
        // Document::add() parameterizes its query and stores the value as given: escaping
        // it here would write the backslashes literally into the document name.
        $input["name"] = $filename;
        $input["upload_file"] = $prefix . $filename;
        $input["_prefix_filename"] = [$prefix];
        $input["mime"] = "application/pdf";
        $input["date_mod"] = date("Y-m-d H:i:s");
        $input["users_id"] = Session::getLoginUserID();
        $input["entities_id"] = $entities_id;
        if ($itemtype == 'Ticket') {
            $input["tickets_id"] = $items_id;
        }
        //Initialisation du document
        $newdoc = $doc->add($input);
        $docitem = new Document_Item();

        //entities_id
        $docitem->add(['itemtype' => $itemtype,
            "documents_id" => $newdoc,
            "items_id" => $items_id,
            "entities_id" => $entities_id]);
        return $docitem;
    }
}
