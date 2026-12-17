<?php
/**
 * კლიენტის ცვლილება — დოკუმენტის გენერაციის ფუნქციები.
 * გადმოტანილია არსებული დოკუმენტების გენერატორიდან (docs-generation), სახელები cc_ / ccwd_ პრეფიქსით,
 * რომ სხვა ფაილის ფუნქციებს არ დაემთხვეს. ლოგიკა არ შეცვლილა.
 */

function cc_contactInfo($contactId) {
    $arContact = array();
    $res = CCrmContact::GetList(array("ID" => "ASC"), array("ID" => $contactId), array());
    if ($arContact = $res->Fetch()) {
        $PHONE = \CCrmFieldMulti::GetList(array(), array('ENTITY_ID' => 'CONTACT', 'TYPE_ID' => 'PHONE', 'VALUE_TYPE' => 'MOBILE|WORK', "ELEMENT_ID" => $arContact["ID"]))->Fetch();
        $MAIL  = \CCrmFieldMulti::GetList(array(), array('ENTITY_ID' => 'CONTACT', 'TYPE_ID' => 'EMAIL', 'VALUE_TYPE' => 'HOME|WORK',  "ELEMENT_ID" => $arContact["ID"]))->Fetch();
        $arContact["PHONE"] = $PHONE["VALUE"];
        $arContact["EMAIL"] = $MAIL["VALUE"];
        return $arContact;
    }
    return $arContact;
}

function cc_companyInfo($companyId) {
    $arContact = array();
    $res = CCrmCompany::GetList(array("ID" => "ASC"), array("ID" => $companyId), array());
    if ($arContact = $res->Fetch()) {
        $PHONE = \CCrmFieldMulti::GetList(array(), array('ENTITY_ID' => 'COMPANY', 'TYPE_ID' => 'PHONE', 'VALUE_TYPE' => 'MOBILE|WORK', "ELEMENT_ID" => $arContact["ID"]))->Fetch();
        $MAIL  = \CCrmFieldMulti::GetList(array(), array('ENTITY_ID' => 'COMPANY', 'TYPE_ID' => 'EMAIL', 'VALUE_TYPE' => 'HOME|WORK',  "ELEMENT_ID" => $arContact["ID"]))->Fetch();
        $arContact["PHONE"] = $PHONE["VALUE"];
        $arContact["EMAIL"] = $MAIL["VALUE"];
        return $arContact;
    }
    return $arContact;
}

function cc_iblockElements($arFilter) {
    $arElements = array();
    $res = CIBlockElement::GetList(array("ID" => "ASC"), $arFilter, false, array("nPageSize" => 99999), array());
    while ($ob = $res->GetNextElement()) {
        $arFields = $ob->GetFields();
        $arProps  = $ob->GetProperties();
        $row = array();
        foreach ($arFields as $k => $v) $row[$k] = $v;
        foreach ($arProps  as $k => $p) $row[$k] = $p["VALUE"];
        $arElements[] = $row;
    }
    return $arElements;
}

function cc_addIblockElement($arForAdd, $arProps = array()) {
    $el = new CIBlockElement;
    $arForAdd["PROPERTY_VALUES"] = $arProps;
    if ($id = $el->Add($arForAdd)) return $id;
    return 'Error: ' . $el->LAST_ERROR;
}

function cc_parseDocMeta($name) {
    $parts = explode('$', $name);
    if (count($parts) < 5) return null;

    $langs = explode('-', $parts[1]); // e.g. ['GEO','ENG']

    // For bilingual docs (GEO-ENG, GEO-RUS), GEO is just the base/reference
    // text — the doc should only be offered under its target language (ENG/RUS),
    // not under GEO too. Pure GEO-only docs still match GEO normally.
    $filterLangs = $langs;
    if (count($langs) > 1) {
        $nonGeo = array_values(array_diff($langs, array('GEO')));
        $filterLangs = !empty($nonGeo) ? $nonGeo : $langs;
    }

    return array(
        'sale_type'    => $parts[0],
        'lang_raw'     => $parts[1],
        'langs'        => $langs,
        'filter_langs' => $filterLangs,
        'project'      => $parts[2],
        'product_type' => $parts[3],                // e.g. 'ბინა' / 'საოფისე' / 'ავტოსადგომი'
        'display_name' => $parts[4],
    );
}

function cc_productsTable($dealId, $geo = true) {
    $products = CCrmDeal::LoadProductRows($dealId);
    $head = $geo
        ? array('#', 'პროდუქტის სახელი', 'რაოდენობა', 'ფასი')
        : array('#', 'Product name', 'Quantity', 'Price');
    $total_label = $geo ? 'სულ' : 'Total';

    $t  = "<table style='border-collapse:collapse;margin:0;float:left;'>";
    $t .= "<tr>";
    foreach ($head as $h) $t .= "<th style='padding:10px;border:1px solid black;font-family:sylfaen;'>" . htmlspecialchars($h) . "</th>";
    $t .= "</tr>";

    $n = $totalQty = $totalPrice = 0;
    foreach ($products as $product) {
        $n++;
        $name  = htmlspecialchars($product["PRODUCT_NAME"] ?? '');
        $qty   = (float)($product["QUANTITY"] ?? 0);
        $price = (float)($product["PRICE"] ?? 0);
        $totalQty   += $qty;
        $totalPrice += $qty * $price;
        $t .= "<tr>
            <td style='padding:10px;border:1px solid black;text-align:center;'>$n</td>
            <td style='padding:10px;border:1px solid black;font-family:sylfaen;'>$name</td>
            <td style='padding:10px;border:1px solid black;text-align:center;'>" . number_format($qty, 2, '.', '') . "</td>
            <td style='padding:10px;border:1px solid black;text-align:center;'>$ " . number_format($price, 2, '.', '') . "</td>
        </tr>";
    }
    $t .= "<tr>
        <td colspan='2' style='padding:10px;border:1px solid black;font-weight:bold;text-align:right;font-family:sylfaen;'>$total_label</td>
        <td style='padding:10px;border:1px solid black;font-weight:bold;text-align:center;'>" . number_format($totalQty, 2, '.', '') . "</td>
        <td style='padding:10px;border:1px solid black;font-weight:bold;text-align:center;'>$ " . number_format($totalPrice, 2, '.', '') . "</td>
    </tr>";
    $t .= "</table>";
    return $t;
}

/**
 * Payment schedule table.
 * $lang accepts 'GEO', 'ENG', 'RUS' (anything else falls back to ENG labels).
 */
function cc_scheduleTable($data, $totalPrice, $lang) {
    mb_internal_encoding('UTF-8');

    $lang = strtoupper($lang);

    $headerLabels = array(
        'GEO' => array('date' => 'გადახდის დრო',   'amount' => 'თანხა $',           'remaining' => 'დარჩენილი თანხა $'),
        'ENG' => array('date' => 'payment date',    'amount' => 'amount $',          'remaining' => 'remaining amount $'),
        'RUS' => array('date' => 'дата платежа',    'amount' => 'сумма $',           'remaining' => 'остаток $'),
    );
    $h = $headerLabels[$lang] ?? $headerLabels['ENG'];
    $labelDate      = $h['date'];
    $labelAmount    = $h['amount'];
    $labelRemaining = $h['remaining'];

    // Georgian source text -> translated payment-type labels, per language
    $paymentLabelsByLang = array(
        'ENG' => array(
            'პირველადი შენატანი' => 'Initial payment',
            'ბოლო გადახდა'       => 'Final payment',
            'პირველი გადახდა'    => 'First payment',
            'რესტრუქტურიზაცია'   => 'Restructured',
            'ბოლო შენატანი'      => 'Last payment',
        ),
        'RUS' => array(
            'პირველადი შენატანი' => 'Первичная оплата',
            'ბოლო გადახდა'       => 'Итоговый платёж',
            'პირველი გადახდა'    => 'Первый платёж',
            'რესტრუქტურიზაცია'   => 'Реструктуризация',
            'ბოლო შენატანი'      => 'Последняя оплата',
        ),
    );
    $paymentLabels = $paymentLabelsByLang[$lang] ?? array();

    $t  = "<table style='border-collapse:collapse;width:85%;font-family:Arial,sans-serif;margin:auto;'>";
    $t .= "<thead><tr style='background-color:#f2f2f2;'>";
    foreach (array('#', $labelDate, $labelAmount, $labelRemaining) as $hd) {
        $t .= "<th style='border:1px solid black;padding:2px;text-align:center;font-weight:bold;font-size:10px;font-family:sylfaen;'>" . htmlspecialchars($hd) . "</th>";
    }
    $t .= "</tr></thead><tbody>";

    foreach ($data as $row) {
        $payment = $row["payment"];
        $date    = $row["date"];
        $amount  = (float)$row["amount"];

        if ($lang !== 'GEO' && isset($paymentLabels[$payment])) {
            $payment = $paymentLabels[$payment];
        }

        $totalPrice -= $amount;
        $t .= "<tr>
            <td style='border:1px solid black;padding:2px;text-align:center;font-size:10px;font-family:sylfaen;'>$payment</td>
            <td style='border:1px solid black;padding:2px;text-align:center;font-size:10px;font-family:sylfaen;'>$date</td>
            <td style='border:1px solid black;padding:2px;text-align:center;font-size:10px;font-family:sylfaen;'>" . number_format($amount, 2, '.', ',') . "</td>
            <td style='border:1px solid black;padding:2px;text-align:center;font-size:10px;font-family:sylfaen;'>" . number_format($totalPrice, 2, '.', ',') . "</td>
        </tr>";
    }

    $t .= "</tbody></table>";
    return $t;
}

function ccwd_rpr_signature(DOMElement $run): string {
    foreach ($run->childNodes as $c) {
        if ($c instanceof DOMElement && $c->localName === 'rPr') {
            return $c->ownerDocument->saveXML($c);
        }
    }
    return '';
}

function ccwd_generate_drawing_xml($rId, $wPx, $hPx) {
    $wEmu = round($wPx * 9525);
    $hEmu = round($hPx * 9525);
    $id   = rand(1000, 9999);
    return '
    <w:r xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
        <w:drawing>
            <wp:inline distT="0" distB="0" distL="0" distR="0" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">
                <wp:extent cx="' . $wEmu . '" cy="' . $hEmu . '"/>
                <wp:effectExtent l="0" t="0" r="0" b="0"/>
                <wp:docPr id="' . $id . '" name="Image ' . $id . '"/>
                <wp:cNvGraphicFramePr><a:graphicFrameLocks xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" noChangeAspect="1"/></wp:cNvGraphicFramePr>
                <a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">
                    <a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">
                        <pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
                            <pic:nvPicPr>
                                <pic:cNvPr id="' . $id . '" name="Picture ' . $id . '"/>
                                <pic:cNvPicPr/>
                            </pic:nvPicPr>
                            <pic:blipFill>
                                <a:blip r:embed="' . $rId . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/>
                                <a:stretch><a:fillRect/></a:stretch>
                            </pic:blipFill>
                            <pic:spPr>
                                <a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $wEmu . '" cy="' . $hEmu . '"/></a:xfrm>
                                <a:prstGeom prst="rect"><a:avLst/></a:prstGeom>
                            </pic:spPr>
                        </pic:pic>
                    </a:graphicData>
                </a:graphic>
            </wp:inline>
        </w:drawing>
    </w:r>';
}

function ccwd_replace_placeholder_with_xml($dom, $xp, $placeholder, $xmlFragment) {
    if (empty($xmlFragment)) return;
    $nodes = array();
    foreach ($xp->query('//w:t') as $tNode) {
        if (strpos($tNode->nodeValue, $placeholder) !== false) $nodes[] = $tNode;
    }
    foreach ($nodes as $tNode) {
        $parentRun  = $tNode->parentNode;
        $parentPara = $parentRun->parentNode;
        $importDoc  = new DOMDocument();
        @$importDoc->loadXML($xmlFragment);
        $importedNode = $dom->importNode($importDoc->documentElement, true);
        if ($importedNode->localName === 'tbl') {
            $parentPara->parentNode->insertBefore($importedNode, $parentPara);
            $parentPara->parentNode->removeChild($parentPara);
        } else {
            $parentPara->insertBefore($importedNode, $parentRun);
            $parentPara->removeChild($parentRun);
        }
    }
}

function ccwd_merge_runs_in_paragraph(DOMElement $para, DOMXPath $xp): void {
    $changed = true;
    while ($changed) {
        $changed = false;
        $runs    = array();
        foreach ($para->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'r') $runs[] = $child;
        }
        $i = 0;
        while ($i < count($runs) - 1) {
            $a = $runs[$i]; $b = $runs[$i + 1];
            $aTexts = $xp->query('w:t', $a);
            $bTexts = $xp->query('w:t', $b);
            $aHasOther = $bHasOther = false;
            foreach ($a->childNodes as $c) if ($c instanceof DOMElement && !in_array($c->localName, ['rPr','t'], true)) { $aHasOther = true; break; }
            foreach ($b->childNodes as $c) if ($c instanceof DOMElement && !in_array($c->localName, ['rPr','t'], true)) { $bHasOther = true; break; }
            if ($aHasOther || $bHasOther || $aTexts->length === 0 || $bTexts->length === 0) { $i++; continue; }
            $combinedPreview = '';
            foreach ($aTexts as $t) $combinedPreview .= $t->nodeValue;
            foreach ($bTexts as $t) $combinedPreview .= $t->nodeValue;
            $signaturesMatch    = (ccwd_rpr_signature($a) === ccwd_rpr_signature($b));
            $looksLikePlaceholder = strpos($combinedPreview, '$') !== false;
            if (!$signaturesMatch && !$looksLikePlaceholder) { $i++; continue; }
            $combined = '';
            foreach ($aTexts as $t) $combined .= $t->nodeValue;
            foreach ($bTexts as $t) $combined .= $t->nodeValue;
            foreach (iterator_to_array($aTexts) as $t) $a->removeChild($t);
            $wns  = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $newT = $a->ownerDocument->createElementNS($wns, 'w:t');
            $newT->setAttribute('xml:space', 'preserve');
            $newT->appendChild($a->ownerDocument->createTextNode($combined));
            $a->appendChild($newT);
            $b->parentNode->removeChild($b);
            array_splice($runs, $i + 1, 1);
            $changed = true;
        }
    }
}

function ccwd_replace_text_node_with_breaks(DOMElement $tNode, string $text): void {
    $run  = $tNode->parentNode;
    if (!$run instanceof DOMElement) return;
    $dom  = $tNode->ownerDocument;
    $wns  = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $parts    = explode("\n", $text);
    $fragment = $dom->createDocumentFragment();
    foreach ($parts as $idx => $part) {
        if ($idx > 0) $fragment->appendChild($dom->createElementNS($wns, 'w:br'));
        if ($part !== '') {
            $t = $dom->createElementNS($wns, 'w:t');
            $t->setAttribute('xml:space', 'preserve');
            $t->appendChild($dom->createTextNode($part));
            $fragment->appendChild($t);
        }
    }
    $run->insertBefore($fragment, $tNode);
    $run->removeChild($tNode);
}

function ccwd_html_table_to_ooxml(string $html): string {
    $hdoc = new DOMDocument();
    libxml_use_internal_errors(true);
    $hdoc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $hxp = new DOMXPath($hdoc);

    $table = $hxp->query('//table')->item(0);
    if (!$table) return '';

    $colPcts = array();
    foreach ($hxp->query('.//colgroup/col', $table) as $col) {
        if (preg_match('/width\s*:\s*([\d.]+)%/', $col->getAttribute('style'), $m)) {
            $colPcts[] = floatval($m[1]);
        }
    }
    $totalDxa = 9000;
    $gridCols = array();
    foreach ($colPcts as $p) $gridCols[] = (int)round($totalDxa * $p / 100);

    $o  = '<w:tbl xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">';
    $o .= '<w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>';
    foreach (['top','left','bottom','right','insideH','insideV'] as $s) {
        $o .= '<w:' . $s . ' w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
    }
    $o .= '</w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr>';
    if ($gridCols) {
        $o .= '<w:tblGrid>';
        foreach ($gridCols as $w) $o .= '<w:gridCol w:w="' . $w . '"/>';
        $o .= '</w:tblGrid>';
    }

    $extractColor = function(string $style): string {
        if (preg_match('/background-color\s*:\s*#([0-9a-fA-F]{6})/i', $style, $m)) return strtoupper($m[1]);
        if (preg_match('/background-color\s*:\s*#([0-9a-fA-F]{3})\b/i', $style, $m)) {
            $s = $m[1]; return strtoupper($s[0].$s[0].$s[1].$s[1].$s[2].$s[2]);
        }
        return '';
    };
    $extractFontColor = function(string $style): string {
        if (preg_match('/(?:^|;)\s*color\s*:\s*#([0-9a-fA-F]{6})/i', $style, $m)) return strtoupper($m[1]);
        if (preg_match('/(?:^|;)\s*color\s*:\s*(white|#fff)\b/i', $style)) return 'FFFFFF';
        return '';
    };

    foreach ($hxp->query('.//tr', $table) as $tr) {
        $firstStyle = '';
        foreach ($tr->childNodes as $fc) if ($fc instanceof DOMElement) { $firstStyle = $fc->getAttribute('style'); break; }
        if (stripos($firstStyle, 'display:none') !== false) continue;

        $trStyle   = $tr->getAttribute('style');
        $trBgColor = $extractColor($trStyle);
        $isHeaderRow = ($tr->parentNode instanceof DOMElement && strtolower($tr->parentNode->localName) === 'thead');

        $o .= $isHeaderRow
            ? '<w:tr><w:trPr><w:trHeight w:val="400" w:hRule="atLeast"/><w:tblHeader/></w:trPr>'
            : '<w:tr><w:trPr><w:trHeight w:val="400" w:hRule="atLeast"/></w:trPr>';

        $cells  = $hxp->query('./th | ./td', $tr);
        $colIdx = 0;
        foreach ($cells as $cell) {
            $cellStyle = $cell->getAttribute('style');
            $isTh      = strtolower($cell->localName) === 'th';
            $bgColor   = $extractColor($cellStyle) ?: $trBgColor;
            $fontColor = $extractFontColor($cellStyle) ?: $extractFontColor($trStyle);
            $align     = 'left';
            if (preg_match('/text-align\s*:\s*(\w+)/i', $cellStyle, $m)) $align = strtolower($m[1]);
            $colspanAttr = $cell->getAttribute('colspan');
            $colspan     = $colspanAttr ? max(1, (int)$colspanAttr) : 1;
            $cellW       = 0;
            for ($c = 0; $c < $colspan; $c++) $cellW += $gridCols[$colIdx + $c] ?? 0;
            if ($cellW === 0) $cellW = (int)round($totalDxa / max($cells->length, 1));

            $cellText = '';
            $hasBold  = false;
            foreach ($cell->childNodes as $cn) {
                if ($cn instanceof DOMElement && in_array(strtolower($cn->localName), ['b','strong'], true)) $hasBold = true;
                $cellText .= $cn->textContent;
            }
            $cellText = trim($cellText);

            $jcMap = ['center'=>'center','right'=>'right','justify'=>'both','left'=>'left'];
            $jc    = $jcMap[$align] ?? 'left';

            $o .= '<w:tc><w:tcPr>';
            $o .= '<w:tcW w:w="' . $cellW . '" w:type="dxa"/>';
            if ($colspan > 1) $o .= '<w:gridSpan w:val="' . $colspan . '"/>';
            $o .= '<w:tcBorders>';
            foreach (['top','left','bottom','right'] as $s) {
                $o .= '<w:' . $s . ' w:val="single" w:sz="4" w:space="0" w:color="000000"/>';
            }
            $o .= '</w:tcBorders>';
            if ($bgColor !== '') $o .= '<w:shd w:val="clear" w:color="auto" w:fill="' . $bgColor . '"/>';
            $o .= '<w:vAlign w:val="center"/></w:tcPr>';
            $o .= '<w:p><w:pPr><w:jc w:val="' . $jc . '"/><w:spacing w:before="0" w:after="0"/></w:pPr>';
            $o .= '<w:r><w:rPr>';
            $o .= '<w:rFonts w:ascii="FreeSerif" w:hAnsi="FreeSerif" w:cs="FreeSerif"/>';
            $o .= '<w:sz w:val="22"/><w:szCs w:val="22"/>';
            if ($isTh || $hasBold) $o .= '<w:b/><w:bCs/>';
            if ($fontColor !== '') $o .= '<w:color w:val="' . $fontColor . '"/>';
            $o .= '</w:rPr>';
            $o .= '<w:t xml:space="preserve">' . htmlspecialchars($cellText, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t>';
            $o .= '</w:r></w:p></w:tc>';
            $colIdx += $colspan;
        }
        $o .= '</w:tr>';
    }
    $o .= '</w:tbl>';
    return $o;
}

function cc_generateDocument($fileData, $variables, $convertToPdf = true) {
    $tempDocx = tempnam(sys_get_temp_dir(), 'fmg_') . '.docx';
    file_put_contents($tempDocx, $fileData);

    $zip = new ZipArchive();
    if ($zip->open($tempDocx) !== true) {
        @unlink($tempDocx);
        throw new Exception("Cannot open DOCX");
    }

    $documentXml = $zip->getFromName('word/document.xml');
    $relsXml     = $zip->getFromName('word/_rels/document.xml.rels');
    if ($documentXml === false) {
        $zip->close(); @unlink($tempDocx);
        throw new Exception("document.xml not found");
    }

    $dom = new DOMDocument();
    $dom->preserveWhiteSpace = true;
    @$dom->loadXML($documentXml);
    $xp = new DOMXPath($dom);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

    foreach ($xp->query('//w:p') as $para) ccwd_merge_runs_in_paragraph($para, $xp);

    $scalars   = array();
    $tableVars = array();
    $imageVars = array();

    foreach ($variables as $var) {
        $type = $var['VarType'] ?? '';
        if ($type === 'T') {
            $tableVars[$var['VarName']] = $var['VarValue'];
        } elseif ($type === 'P' && !empty($var['VarValue'])) {
            $imageVars[$var['VarName']] = $var;
        } else {
            $scalars[$var['VarName']] = (string)($var['VarValue'] ?? '');
        }
    }

    uksort($scalars, fn($a, $b) => strlen($b) - strlen($a));
    foreach ($xp->query('//w:t') as $tNode) {
        $replaced = str_replace(array_keys($scalars), array_values($scalars), $tNode->nodeValue);
        if ($replaced !== $tNode->nodeValue) {
            if (strpos($replaced, "\n") !== false) {
                ccwd_replace_text_node_with_breaks($tNode, $replaced);
            } else {
                $tNode->nodeValue = htmlspecialchars($replaced, ENT_XML1);
            }
        }
    }

    foreach ($tableVars as $placeholder => $html) {
        if (empty($html)) continue;
        ccwd_replace_placeholder_with_xml($dom, $xp, $placeholder, ccwd_html_table_to_ooxml($html));
    }

    if (!empty($imageVars)) {
        $relsDom = new DOMDocument();
        $relsDom->loadXML($relsXml);
        foreach ($imageVars as $placeholder => $imgData) {
            $rId       = 'rIdImg' . uniqid();
            $imagePath = 'word/media/' . $rId . '.jpg';
            $zip->addFromString($imagePath, base64_decode($imgData['VarValue']));
            $relNode = $relsDom->createElement('Relationship');
            $relNode->setAttribute('Id', $rId);
            $relNode->setAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image');
            $relNode->setAttribute('Target', 'media/' . $rId . '.jpg');
            $relsDom->documentElement->appendChild($relNode);
            ccwd_replace_placeholder_with_xml($dom, $xp, $placeholder, ccwd_generate_drawing_xml($rId, $imgData['Width'] ?? 250, $imgData['Heigh'] ?? 350));
        }
        $zip->addFromString('word/_rels/document.xml.rels', $relsDom->saveXML());
    }

    $documentXmlStr = $dom->saveXML();
    $documentXmlStr = str_replace(
        ['w:ascii="Sylfaen"', 'w:hAnsi="Sylfaen"', 'w:cs="Sylfaen"', 'w:eastAsia="Sylfaen"'],
        ['w:ascii="FreeSerif"', 'w:hAnsi="FreeSerif"', 'w:cs="FreeSerif"', 'w:eastAsia="FreeSerif"'],
        $documentXmlStr
    );
    $zip->addFromString('word/document.xml', $documentXmlStr);

    $settingsXml = $zip->getFromName('word/settings.xml');
    if ($settingsXml !== false) {
        $settingsXml = str_replace(
            '</w:settings>',
            '<w:embedTrueTypeFonts/><w:embedSystemFonts/></w:settings>',
            $settingsXml
        );
        $zip->addFromString('word/settings.xml', $settingsXml);
    }
    $zip->close();

    if ($convertToPdf) {
        $pdfData = cc_docxToPdf($tempDocx);
        @unlink($tempDocx);
        return $pdfData;
    }
    $result = file_get_contents($tempDocx);
    @unlink($tempDocx);
    return $result;
}

function cc_docxToPdf($docxPath) {
    $outputDir   = sys_get_temp_dir();
    $loConfigDir = sys_get_temp_dir() . '/lo_config_' . uniqid();
    mkdir($loConfigDir, 0777, true);
    putenv('HOME=/tmp');
    putenv('DCONF_PROFILE=/dev/null');

    $cmd = sprintf(
        'libreoffice --headless --norestore --nofirststartwizard -env:UserInstallation=file://%s --convert-to pdf --outdir %s %s 2>&1',
        escapeshellarg($loConfigDir),
        escapeshellarg($outputDir),
        escapeshellarg($docxPath)
    );
    exec($cmd, $output, $exitCode);

    array_map('unlink', glob($loConfigDir . '/*'));
    @rmdir($loConfigDir);

    $pdfPath = $outputDir . '/' . pathinfo($docxPath, PATHINFO_FILENAME) . '.pdf';
    if ($exitCode === 0 && file_exists($pdfPath)) {
        $data = file_get_contents($pdfPath);
        @unlink($pdfPath);
        return $data;
    }
    throw new Exception('LibreOffice conversion failed: ' . implode(' ', $output));
}