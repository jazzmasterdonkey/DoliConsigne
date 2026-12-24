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
 * \file       returned.php
 * \ingroup    doliconsigne
 * \brief      Entry of the deposit bottles returned, from a delivery note or from a draft invoice
 */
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
require_once DOL_DOCUMENT_ROOT.'/expedition/class/expedition.class.php';
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array('sendings', 'bills', 'doliconsigne@doliconsigne'));

if (!isModEnabled('doliconsigne') || !$user->hasRight('doliconsigne', 'creer')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$shipid = GETPOSTINT('shipid');
$facid = GETPOSTINT('facid');

$editable = true;
if ($facid > 0) {
	restrictedArea($user, 'facture', $facid, '', '', 'fk_soc', 'rowid');
	// Same condition as the button of the invoice card: a validated invoice must not be modified
	$invoice = new Facture($db);
	$editable = ($invoice->fetch($facid) > 0 && (int) $invoice->status === Facture::STATUS_DRAFT && (int) $invoice->type === Facture::TYPE_STANDARD);
	$shipments = doliconsigneInvoiceShipments($db, $facid);
	$backurl = DOL_URL_ROOT.'/compta/facture/card.php?facid='.$facid;
} elseif ($shipid > 0) {
	restrictedArea($user, 'expedition', $shipid, '');
	$shipments = array($shipid);
	$backurl = DOL_URL_ROOT.'/expedition/card.php?id='.$shipid;
} else {
	accessforbidden();
}

$cats = doliconsigneCategories($db);
$active = array();
foreach ($cats as $c) {
	if ($c->active) {
		$active[$c->rowid] = $c;
	}
}

// One block per delivery note: delivered categories first, then the other active ones (bottles brought back although not delivered)
$rows = array();
foreach ($shipments as $id) {
	$exp = new Expedition($db);
	if ($exp->fetch($id) > 0 && doliconsigneThirdpartyActive($db, (int) $exp->socid)) {
		$fig = doliconsigneShipmentFigures($db, $id);
		if (!empty($fig['cats'])) {
			$rows[] = array($exp, $fig);
		}
	}
}
$direct = array();
if ($facid > 0) {
	$direct = doliconsigneInvoiceDirectReturns($db, $facid);
}

/*
 * Actions
 */
if ($action == 'save' && $editable) {
	$error = 0;
	foreach ($rows as $r) {
		list($exp, $fig) = $r;
		$qtys = array();
		foreach (array_keys($fig['cats'] + $active) as $cid) {
			$v = (float) price2num(GETPOST('s'.$exp->id.'_'.$cid, 'alphanohtml'));
			$qtys[$cid] = $v > 0 ? $v : 0;
		}
		if (doliconsigneSaveReturns($db, $user, 'expedition', (int) $exp->id, $qtys) < 0) {
			$error++;
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
	if ($facid > 0) {
		$qtys = array();
		foreach (array_keys($active + $direct) as $cid) {
			$v = (float) price2num(GETPOST('f_'.$cid, 'alphanohtml'));
			$qtys[$cid] = $v > 0 ? $v : 0;
		}
		if (doliconsigneSaveReturns($db, $user, 'facture', $facid, $qtys) < 0) {
			$error++;
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
	if (!$error) {
		setEventMessages($langs->trans('DepositReturnedSaved'), null, 'mesgs');
		header('Location: '.$backurl);
		exit;
	}
}

/*
 * View
 */
llxHeader('', $langs->trans('EnterDepositReturned'));
print load_fiche_titre($langs->trans('EnterDepositReturned'), '', 'fa-recycle');

if (!$editable) {
	print '<div class="warning">'.$langs->trans('DepositInvoiceNotDraft').'</div>';
} elseif (empty($rows) && $facid <= 0) {
	print '<div class="warning">'.$langs->trans('DepositNoShipment').'</div>';
} else {
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="save">';
	print '<input type="hidden" name="shipid" value="'.((int) $shipid).'">';
	print '<input type="hidden" name="facid" value="'.((int) $facid).'">';
	$first = true;
	foreach ($rows as $r) {
		list($exp, $fig) = $r;
		print '<div class="div-table-responsive-no-min"><table class="noborder">';
		print '<tr class="liste_titre"><td>'.$exp->getNomUrl(1).'</td><td class="right">'.$langs->trans('DepositDeliveredShort').'</td><td class="right">'.$langs->trans('DepositReturned').'</td></tr>';
		foreach (($fig['cats'] + $active) as $cid => $c) {
			$label = is_array($c) ? $c['label'] : $c->label;
			$delivered = is_array($c) ? $c['delivered'] : 0;
			$ret = is_array($c) ? $c['returned'] : 0;
			$name = 's'.$exp->id.'_'.$cid;
			$cur = GETPOST($name, 'alphanohtml') !== '' ? GETPOST($name, 'alphanohtml') : ($ret > 0 ? price2num($ret, 'MS') : '');
			print '<tr class="oddeven"><td>'.dol_escape_htmltag($label).'</td><td class="right">'.($delivered > 0 ? price2num($delivered, 'MS') : '').'</td>';
			print '<td class="right"><input type="text" size="6" name="'.$name.'" value="'.dol_escape_htmltag((string) $cur).'"'.($first && $delivered > 0 ? ' autofocus' : '').'></td></tr>';
			if ($delivered > 0) {
				$first = false;
			}
		}
		print '</table></div><br>';
	}
	if ($facid > 0) {
		print '<div class="div-table-responsive-no-min"><table class="noborder">';
		print '<tr class="liste_titre"><td>'.$langs->trans('DepositReturnedDirect').'</td><td></td><td class="right">'.$langs->trans('DepositReturned').'</td></tr>';
		foreach (($active + array_diff_key($cats, $active)) as $cid => $c) {
			if (!$c->active && empty($direct[$cid])) {
				continue;
			}
			$name = 'f_'.$cid;
			$cur = GETPOST($name, 'alphanohtml') !== '' ? GETPOST($name, 'alphanohtml') : (!empty($direct[$cid]) ? price2num($direct[$cid], 'MS') : '');
			print '<tr class="oddeven"><td>'.dol_escape_htmltag($c->label).'</td><td class="right">'.price($c->amount).'</td>';
			print '<td class="right"><input type="text" size="6" name="'.$name.'" value="'.dol_escape_htmltag((string) $cur).'"'.($first ? ' autofocus' : '').'></td></tr>';
			$first = false;
		}
		print '</table></div><br>';
	}
	print '<input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"> ';
	print '<a class="button button-cancel" href="'.dol_escape_htmltag($backurl).'">'.$langs->trans('Cancel').'</a>';
	print '</form>';
	print '<br><span class="opacitymedium">'.$langs->trans('DepositReturnedPageHelp').'</span>';
}
llxFooter();
$db->close();
