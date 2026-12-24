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
 * \file       pos_return.php
 * \ingroup    doliconsigne
 * \brief      TakePOS popup: bottles brought back by the customer, per deposit category, on the current sale
 */
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
// Every action of this page modifies data: Dolibarr must refuse it without a security token, whatever the setup and the HTTP method
if (!defined('CSRFCHECK_WITH_TOKEN')) {
	define('CSRFCHECK_WITH_TOKEN', '1');
}

$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array('bills', 'doliconsigne@doliconsigne'));

if (!isModEnabled('doliconsigne') || !isModEnabled('takepos') || !$user->hasRight('takepos', 'run')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$place = GETPOST('place', 'alphanohtml');
$invoiceid = GETPOSTINT('invoiceid');

$terminal = isset($_SESSION['takeposterminal']) ? $_SESSION['takeposterminal'] : '';
$invoice = new Facture($db);
$valid = false;
if ($invoiceid > 0) {
	$valid = ($invoice->fetch($invoiceid) > 0);
} elseif ($place !== '' && $terminal !== '') {
	// The sale of this table may exist already (invoice not yet known to the screen)
	$valid = ($invoice->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')') > 0);
	$invoiceid = $valid ? (int) $invoice->id : 0;
}
if ($valid && (int) $invoice->status !== Facture::STATUS_DRAFT && $place !== '' && $terminal !== '') {
	// The sale shown on the screen is finished: use the sale in progress of this table, or start a new one
	$invoice = new Facture($db);
	$valid = ($invoice->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')') > 0);
	$invoiceid = $valid ? (int) $invoice->id : 0;
}
if ($valid && !((int) $invoice->status === Facture::STATUS_DRAFT && $invoice->module_source == 'takepos')) {
	$valid = false;
	$invoiceid = -1; // the invoice open on the screen is not a TakePOS sale: nothing can be added
}
// No sale in progress: one is created when the bottles are saved (a sale with only negative lines is turned into a credit note by TakePOS when it is paid)
$canCreate = (!$valid && $invoiceid == 0 && $place !== '' && $terminal !== '' && getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.$terminal) > 0);

$cats = doliconsigneCategories($db);
$direct = $valid ? doliconsigneInvoiceDirectReturns($db, $invoiceid) : array();
$done = false;

/*
 * Actions
 */
if (($valid || $canCreate) && $action == 'save') {
	$qtys = array();
	foreach ($cats as $cid => $c) {
		if ($c->active || !empty($direct[$cid])) {
			$v = (float) price2num(GETPOST('q_'.$cid, 'alphanohtml'));
			$qtys[$cid] = $v > 0 ? $v : 0;
		}
	}
	if (!$valid && array_sum($qtys) > 0) {
		// Create the sale, the same way TakePOS does when the first item is added
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		$dolnowtzuserrel = dol_now('tzuserrel');
		$invoice = new Facture($db);
		$invoice->socid = getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.$terminal);
		$invoice->date = dol_mktime(0, 0, 0, (int) dol_print_date($dolnowtzuserrel, '%m', 'gmt'), (int) dol_print_date($dolnowtzuserrel, '%d', 'gmt'), (int) dol_print_date($dolnowtzuserrel, '%Y', 'gmt'), 'tzserver');
		$invoice->module_source = 'takepos';
		$invoice->pos_source = $terminal;
		$invoice->entity = !empty($_SESSION['takeposinvoiceentity']) ? $_SESSION['takeposinvoiceentity'] : $conf->entity;
		$db->begin();
		$newid = $invoice->create($user);
		$ok = ($newid > 0) && $db->query("UPDATE ".MAIN_DB_PREFIX."facture SET ref = '(PROV-POS".$db->escape($terminal)."-".$db->escape($place).")' WHERE rowid = ".((int) $newid));
		if ($ok) {
			$db->commit();
			$invoiceid = (int) $newid;
		} else {
			$db->rollback();
			setEventMessages($invoice->error, $invoice->errors, 'errors');
			$invoiceid = 0;
		}
	}
	if ($invoiceid > 0) {
		if (doliconsigneSaveReturns($db, $user, 'facture', $invoiceid, $qtys) > 0) {
			$done = true;
		} else {
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
}

/*
 * View
 */
top_htmlhead('', $langs->trans('EnterDepositReturned'));
print '<body class="bodytakepos" style="margin:0; padding:10px;">'."\n";
if ($done) {
	// Close the popup and reload the sale
	print '<script>parent.$.colorbox.close(); parent.$("#poslines").load("'.DOL_URL_ROOT.'/takepos/invoice.php?place='.dol_escape_js($place).'&invoiceid='.((int) $invoiceid).'");</script>';
} else {
	print load_fiche_titre($langs->trans('EnterDepositReturned'), '', 'fa-recycle');
	if (!$valid && !$canCreate) {
		print '<div class="warning">'.$langs->trans($invoiceid < 0 ? 'DepositPosNotDraft' : 'DepositPosNoSale').'</div>';
	} else {
		print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="save">';
		print '<input type="hidden" name="place" value="'.dol_escape_htmltag($place).'">';
		print '<input type="hidden" name="invoiceid" value="'.((int) $invoiceid).'">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td>'.$langs->trans('DepositCategory').'</td><td class="right">'.$langs->trans('DepositPerUnit').'</td><td class="right">'.$langs->trans('DepositReturned').'</td></tr>';
		$first = true;
		foreach ($cats as $cid => $c) {
			if (!$c->active && empty($direct[$cid])) {
				continue;
			}
			$cur = GETPOST('q_'.$cid, 'alphanohtml') !== '' ? GETPOST('q_'.$cid, 'alphanohtml') : (!empty($direct[$cid]) ? price2num($direct[$cid], 'MS') : '');
			print '<tr class="oddeven"><td style="font-size:1.2em">'.dol_escape_htmltag($c->label).'</td><td class="right">'.price($c->amount).'</td>';
			print '<td class="right"><input type="number" min="0" step="1" style="width:6em; font-size:1.3em; text-align:right" name="q_'.((int) $cid).'" value="'.dol_escape_htmltag((string) $cur).'"'.($first ? ' autofocus' : '').'></td></tr>';
			$first = false;
		}
		print '</table><br>';
		print '<div class="center"><input type="submit" class="button button-save" style="font-size:1.2em; padding:8px 20px" value="'.dol_escape_htmltag($langs->trans('Save')).'"></div>';
		print '</form>';
		print '<br><span class="opacitymedium">'.$langs->trans($valid ? 'DepositPosHelp' : 'DepositPosHelpNew').'</span>';
	}
}
print '</body></html>';
$db->close();
