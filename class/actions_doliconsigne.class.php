<?php
/* Copyright (C) 2026 jazzmasterdonkey
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       class/actions_doliconsigne.class.php
 * \ingroup    doliconsigne
 * \brief      Hooks of the module DoliConsigne: deposit figures on the shipment card and deposit zone on delivery note PDFs
 */
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * Hook class of the module DoliConsigne
 */
class ActionsDoliConsigne
{
	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * @var string Error message
	 */
	public $error = '';

	/**
	 * @var string[] Error messages
	 */
	public $errors = array();

	/**
	 * @var array Hook results, returned to the caller
	 */
	public $results = array();

	/**
	 * @var string String displayed by the caller of the hook
	 */
	public $resprints;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Hook formObjectOptions: delivered deposit on the shipment card.
	 *
	 * @param  array        $parameters Hook parameters
	 * @param  CommonObject $object     Shipment
	 * @param  string       $action     Current action
	 * @return int                      0 : continue
	 */
	public function formObjectOptions($parameters, &$object, &$action)
	{
		global $conf, $langs;
		if (!isset($parameters['context']) || !in_array('expeditioncard', explode(':', $parameters['context']))) {
			return 0;
		}
		if (!is_object($object) || empty($object->id) || !doliconsigneThirdpartyActive($this->db, (int) $object->socid)) {
			return 0;
		}
		$f = doliconsigneShipmentFigures($this->db, (int) $object->id);
		if (empty($f['cats'])) {
			return 0;
		}
		$langs->load('doliconsigne@doliconsigne');
		$out = '';
		foreach ($f['cats'] as $c) {
			$out .= '<div>'.dol_escape_htmltag($c['label']).' : '.$langs->trans('DepositDeliveredValue', price2num($c['delivered'], 'MS'), price($c['delivered'] * $c['unit'], 0, $langs, 1, -1, -1, $conf->currency));
			if ($c['returned'] > 0) {
				$out .= ' — '.$langs->trans('DepositReturnedValue', price2num($c['returned'], 'MS'), price($c['returned'] * $c['unit'], 0, $langs, 1, -1, -1, $conf->currency));
			}
			$out .= '</div>';
		}
		$this->resprints = '<tr class="oddeven"><td>'.$langs->trans('DepositDelivered').'</td><td>'.$out.'</td></tr>';
		return 0;
	}

	/**
	 * Hook addMoreActionsButtons: "Deposit returned" button on the shipment card and on draft invoices.
	 *
	 * @param  array        $parameters Hook parameters
	 * @param  CommonObject $object     Shipment or invoice
	 * @param  string       $action     Current action
	 * @return int                      0 : keep the default buttons
	 */
	public function addMoreActionsButtons($parameters, &$object, &$action)
	{
		global $langs, $user;
		if (!isset($parameters['context']) || !is_object($object) || empty($object->id) || !isModEnabled('doliconsigne') || !$user->hasRight('doliconsigne', 'creer')) {
			return 0;
		}
		$contexts = explode(':', $parameters['context']);
		$url = '';
		if (in_array('expeditioncard', $contexts) && $object->element == 'shipping') {
			if (!doliconsigneThirdpartyActive($this->db, (int) $object->socid)) {
				return 0;
			}
			$f = doliconsigneShipmentFigures($this->db, (int) $object->id);
			if (empty($f['cats'])) {
				return 0;
			}
			$url = dol_buildpath('/doliconsigne/returned.php', 1).'?shipid='.((int) $object->id);
		} elseif (in_array('invoicecard', $contexts) && $object->element == 'facture') {
			if ((int) $object->status !== 0 || (int) $object->type !== 0 || !doliconsigneThirdpartyActive($this->db, (int) $object->socid)) {
				return 0;
			}
			$url = dol_buildpath('/doliconsigne/returned.php', 1).'?facid='.((int) $object->id);
		}
		if ($url !== '') {
			$langs->load('doliconsigne@doliconsigne');
			print dolGetButtonAction('', $langs->trans('EnterDepositReturned'), 'default', $url, '');
		}
		return 0;
	}

	/**
	 * Hook afterPDFCreation: adds the deposit zone on the generated delivery note.
	 * The file is already written; it is re-read, completed and written back.
	 * On any failure the original PDF is left untouched.
	 *
	 * @param  array $parameters Hook parameters (file, object, outputlangs)
	 * @param  mixed $pdfmodel   PDF model that generated the file
	 * @param  string $action    Current action
	 * @return int               0 : continue
	 */
	public function afterPDFCreation($parameters, &$pdfmodel, &$action)
	{
		global $conf, $langs;
		$doc = isset($parameters['object']) ? $parameters['object'] : null;
		if (!is_object($doc) || $doc->element != 'shipping' || empty($parameters['file']) || !getDolGlobalInt('DOLICONSIGNE_BL_ZONE')) {
			return 0;
		}
		if (!isModEnabled('doliconsigne') || !doliconsigneThirdpartyActive($this->db, (int) $doc->socid)) {
			return 0;
		}
		$fig = doliconsigneShipmentFigures($this->db, (int) $doc->id);
		if (empty($fig['cats'])) {
			return 0;
		}
		$file = $parameters['file'];
		$outputlangs = isset($parameters['outputlangs']) && is_object($parameters['outputlangs']) ? $parameters['outputlangs'] : $langs;
		$outputlangs->load('doliconsigne@doliconsigne');

		try {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
			require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
			$pw = !empty($pdfmodel->page_largeur) ? (float) $pdfmodel->page_largeur : 210.0;
			$ph = !empty($pdfmodel->page_hauteur) ? (float) $pdfmodel->page_hauteur : 297.0;
			$ml = !empty($pdfmodel->marge_gauche) ? (float) $pdfmodel->marge_gauche : 10.0;
			$mr = !empty($pdfmodel->marge_droite) ? (float) $pdfmodel->marge_droite : 10.0;
			$mode = getDolGlobalString('DOLICONSIGNE_BL_MODE', 'overlay');
			$height = max(15, (float) getDolGlobalString('DOLICONSIGNE_BL_HEIGHT', '26'), 20 + 7 * count($fig['cats']));
			$fromBottom = (float) getDolGlobalString('DOLICONSIGNE_BL_BOTTOM', '60');

			$pdf = pdf_getInstance(array($pw, $ph));
			if (class_exists('TCPDF')) {
				$pdf->setPrintHeader(false);
				$pdf->setPrintFooter(false);
			}
			$pdf->SetAutoPageBreak(false);
			$pdf->SetMargins(0, 0, 0);
			$pagecount = $pdf->setSourceFile($file);
			// Last page of the original, and of the copy when the model appended one
			$zonePages = array($pagecount);
			$copyStart = $this->findCopyStart($pdf, $file, $pagecount, getDolGlobalString('DOLICONSIGNE_BL_COPY_WORD', 'COPIE'));
			if ($copyStart > 1) {
				array_unshift($zonePages, $copyStart - 1);
			}
			for ($i = 1; $i <= $pagecount; $i++) {
				$pdf->AddPage();
				$tpl = $pdf->importPage($i);
				$pdf->useTemplate($tpl);
				if (in_array($i, $zonePages)) {
					if ($mode == 'newpage') {
						$pdf->AddPage();
						$this->drawZone($pdf, $outputlangs, $fig, $ml, 20, $pw - $ml - $mr, $height, false);
					} else {
						$this->drawZone($pdf, $outputlangs, $fig, $ml, $ph - $fromBottom - $height, $pw - $ml - $mr, $height, true);
					}
				}
			}
			$tmp = $file.'.doliconsigne.tmp';
			$pdf->Output($tmp, 'F');
			if (dol_is_file($tmp) && dol_filesize($tmp) > 0) {
				dol_move($tmp, $file, 0, 1, 0, 0);
			}
		} catch (Throwable $e) {
			dol_syslog('doliconsigne afterPDFCreation: '.$e->getMessage(), LOG_ERR);
		}
		return 0;
	}

	/**
	 * Find the first page of the copy appended by some delivery note models (page stamped with a word such as COPIE).
	 * Works whatever the order in which the hooks and the model produced the copy: when there is no stamped page,
	 * the file is a single document. Returns 0 when no copy is found.
	 *
	 * @param  TCPDF  $pdf       PDF object with the source file loaded
	 * @param  string $file      Source file
	 * @param  int    $pagecount Number of pages
	 * @param  string $word      Word stamped on the copy pages
	 * @return int               1-based index of the first copy page, 0 if none
	 */
	protected function findCopyStart($pdf, $file, $pagecount, $word)
	{
		if ($word === '' || empty($pdf->parsers[$file])) {
			return 0;
		}
		try {
			$parser = $pdf->parsers[$file];
			for ($i = 1; $i <= $pagecount; $i++) {
				$parser->setPageno($i);
				if (strpos($parser->getContent(), $word) !== false) {
					return $i;
				}
			}
		} catch (Throwable $e) {
			dol_syslog('doliconsigne findCopyStart: '.$e->getMessage(), LOG_WARNING);
		}
		return 0;
	}

	/**
	 * Draw the deposit zone: one row per category (delivered, bottles returned, amount to deduct) and a total row.
	 *
	 * @param  TCPDF     $pdf         PDF object
	 * @param  Translate $outputlangs Output language
	 * @param  array     $fig         Figures (see doliconsigneShipmentFigures)
	 * @param  float     $x           Left (mm)
	 * @param  float     $y           Top (mm)
	 * @param  float     $w           Width (mm)
	 * @param  float     $h           Height (mm)
	 * @param  bool      $mask        Fill the box in white to hide what is underneath
	 * @return void
	 */
	protected function drawZone($pdf, $outputlangs, $fig, $x, $y, $w, $h, $mask)
	{
		global $conf;
		$font = pdf_getPDFFont($outputlangs);
		$size = pdf_getPDFFontSize($outputlangs);
		$pdf->SetDrawColor(128, 128, 128);
		$pdf->SetFillColor(255, 255, 255);
		$pdf->SetTextColor(0, 0, 0);
		$pdf->Rect($x, $y, $w, $h, $mask ? 'DF' : 'D');
		$pdf->SetFont($font, 'B', $size);
		$pdf->SetXY($x + 2, $y + 1.5);
		$pdf->MultiCell($w - 4, 4, $this->zoneText($outputlangs, 'DepositZoneTitle'), 0, 'L');
		$ry = $y + 7;
		$anyReturned = false;
		foreach ($fig['cats'] as $c) {
			$pdf->SetFont($font, '', $size - 1);
			// Category, bottles delivered x unit = amount
			$pdf->SetXY($x + 2, $ry);
			$pdf->MultiCell(48, 4, $outputlangs->convToOutputCharset($c['label']), 0, 'L');
			$pdf->SetXY($x + 50, $ry);
			$pdf->MultiCell(40, 4, price2num($c['delivered'], 'MS').' x '.$this->zoneMoney($outputlangs, $c['unit']).' = '.$this->zoneMoney($outputlangs, $c['delivered'] * $c['unit']), 0, 'L');
			// Bottles returned [ ] x unit = [ ]
			$pdf->SetXY($x + 90, $ry);
			$pdf->MultiCell(24, 4, $this->zoneText($outputlangs, 'DepositZoneReturnedShort'), 0, 'R');
			if ($c['returned'] > 0) {
				$anyReturned = true;
				$pdf->SetFont($font, 'B', $size - 1);
				$pdf->SetXY($x + 116, $ry);
				$pdf->MultiCell(14, 4, (string) price2num($c['returned'], 'MS'), 0, 'C');
			} else {
				$pdf->Rect($x + 116, $ry - 1, 14, 6);
			}
			$pdf->SetFont($font, '', $size - 1);
			$pdf->SetXY($x + 131, $ry);
			$pdf->MultiCell(22, 4, 'x '.$this->zoneMoney($outputlangs, $c['unit']).' =', 0, 'C');
			if ($c['returned'] > 0) {
				$pdf->SetFont($font, 'B', $size - 1);
				$pdf->SetXY($x + 154, $ry);
				$pdf->MultiCell(24, 4, $this->zoneMoney($outputlangs, $c['returned'] * $c['unit']), 0, 'C');
			} else {
				$pdf->Rect($x + 154, $ry - 1, 24, 6);
			}
			$ry += 7;
		}
		// Totals: delivered, and total to deduct
		$pdf->SetFont($font, 'B', $size - 1);
		$pdf->SetXY($x + 2, $ry);
		$pdf->MultiCell(98, 4, $this->zoneText($outputlangs, 'DepositZoneDelivered', price2num($fig['units'], 'MS'), $this->zoneMoney($outputlangs, $fig['amount']).' '.$conf->currency), 0, 'L');
		$pdf->SetFont($font, '', $size - 1);
		$pdf->SetXY($x + 90, $ry);
		$pdf->MultiCell(62, 4, $this->zoneText($outputlangs, 'DepositZoneTotal'), 0, 'R');
		if ($fig['returned'] > 0) {
			$pdf->SetFont($font, 'B', $size - 1);
			$pdf->SetXY($x + 154, $ry);
			$pdf->MultiCell(24, 4, $this->zoneMoney($outputlangs, $fig['returned_amount']), 0, 'C');
		} else {
			$pdf->Rect($x + 154, $ry - 1, 24, 6);
		}
		$pdf->SetFont($font, '', $size - 1);
		$pdf->SetXY($x + 179, $ry);
		$pdf->MultiCell(11, 4, $conf->currency, 0, 'L');
		$pdf->SetFont($font, '', $size - 2);
		$pdf->SetXY($x + 2, $y + $h - 5);
		$pdf->MultiCell($w - 4, 3, $this->zoneText($outputlangs, 'DepositZoneFoot'), 0, 'L');
	}

	/**
	 * Translated text in the character set of the PDF.
	 *
	 * @param  Translate $outputlangs Output language
	 * @param  string    $key         Translation key
	 * @param  string    $param1      First parameter of the text
	 * @param  string    $param2      Second parameter of the text
	 * @return string
	 */
	private function zoneText($outputlangs, $key, $param1 = '', $param2 = '')
	{
		return $outputlangs->convToOutputCharset($outputlangs->transnoentitiesnoconv($key, $param1, $param2));
	}

	/**
	 * Amount with two decimals, without currency.
	 *
	 * @param  Translate $outputlangs Output language
	 * @param  float     $amount      Amount
	 * @return string
	 */
	private function zoneMoney($outputlangs, $amount)
	{
		return price($amount, 0, $outputlangs, 1, -1, 2);
	}

	/**
	 * Hook doActions (TakePOS sale): payment of a sale whose returned deposits exceed the products sold.
	 * TakePOS refuses it when the customer has no earlier invoice, before Dolibarr 22 it does not record the payment,
	 * and it puts the products sold into the stock. A sale with a positive total is left to TakePOS.
	 *
	 * @param  array        $parameters Hook parameters
	 * @param  CommonObject $object     Sale (invoice)
	 * @param  string       $action     Current action
	 * @return int                      0 : continue
	 */
	public function doActions($parameters, &$object, &$action)
	{
		global $langs, $user;
		if (!isset($parameters['context']) || !in_array('takeposinvoice', explode(':', $parameters['context'])) || $action != 'valid') {
			return 0;
		}
		if (!isModEnabled('doliconsigne') || !$user->hasRight('takepos', 'run') || !doliconsigneIsPosRefund($object)) {
			return 0;
		}
		$terminal = isset($_SESSION['takeposterminal']) ? (string) $_SESSION['takeposterminal'] : '';
		if (doliconsignePosIsClosed($this->db, $terminal)) {
			return 0; // TakePOS displays its own message
		}
		$langs->loadLangs(array('bills', 'banks', 'doliconsigne@doliconsigne'));
		$errors = array();
		$result = doliconsignePayPosRefund($this->db, $user, (int) $object->id, $terminal, GETPOST('pay', 'aZ09'), GETPOSTINT('accountid'), $errors);
		$object->fetch((int) $object->id);
		if ($result < 0) {
			dol_htmloutput_errors($langs->trans('DepositPosRefundFailed'), $errors, 1);
			$action = '';
			return 0;
		}
		// Let TakePOS display the finished sale with its ticket button: its 'history' action reads the sale id in the request
		$_GET['placeid'] = (int) $object->id;
		$action = 'history';
		if (getDolGlobalString('TAKEPOS_AUTO_PRINT_TICKETS')) {
			print '<script type="text/javascript">$(document).ready(function() { $("#buttonprint").click(); });</script>';
		}
		return 0;
	}

	/**
	 * Hook ActionButtons (TakePOS main screen): "Deposit returned" button, opens the entry popup for the current sale.
	 *
	 * @param  array  $parameters Hook parameters
	 * @param  mixed  $object     Not used
	 * @param  string $action     Current action
	 * @return int                0 : add the button to the others
	 */
	public function ActionButtons($parameters, &$object, &$action)
	{
		global $langs, $user;
		if (!isModEnabled('doliconsigne') || !$user->hasRight('takepos', 'run')) {
			return 0;
		}
		$langs->load('doliconsigne@doliconsigne');
		$url = dol_buildpath('/doliconsigne/pos_return.php', 1);
		$this->results = array(array(array(
			'title' => '<span class="fa fa-recycle paddingrightonly"></span><div class="trunc">'.dol_escape_htmltag($langs->trans('EnterDepositReturned')).'</div>',
			'action' => "$.colorbox({href:'".$url."?place='+place+'&invoiceid='+($('#invoiceid').val() || 0), width:'60%', height:'70%', transition:'none', iframe:'true', title:''});",
		)));
		return 0;
	}
}
