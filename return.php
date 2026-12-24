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
 * \file       return.php
 * \ingroup    doliconsigne
 * \brief      Creates a draft credit note refunding the deposit of returned bottles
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
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array('bills', 'companies', 'doliconsigne@doliconsigne'));

if (!isModEnabled('doliconsigne') || !$user->hasRight('doliconsigne', 'creer')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$socid = GETPOSTINT('socid');

// Users restricted to their own customers, and external users, must not work on the other ones
// (restrictedArea() would also require the permission to create third parties for the action "create" of this page)
if ($socid > 0 && !checkUserAccessToObject($user, array('societe'), $socid, '&societe')) {
	accessforbidden();
}

$cats = array();
foreach (doliconsigneCategories($db) as $c) {
	if ($c->active) {
		$cats[$c->rowid] = $c;
	}
}

/*
 * Actions
 */
if (($action == 'create' || $action == 'todraft') && $socid > 0) {
	$soc = new Societe($db);
	$soc->fetch($socid);
	$vat = doliconsigneVatRate();
	$lines = array(); // array(product id, description, unit amount, quantity)
	foreach ($cats as $c) {
		$q = (float) price2num(GETPOST('qty_'.$c->rowid, 'alphanohtml'));
		if ($q > 0) {
			$cat = doliconsigneEnsureProducts($db, $user, $c->rowid);
			if ($cat && $cat->fk_product_return > 0) {
				$lines[] = array($cat->fk_product_return, '', $c->amount, $q);
			}
		}
	}
	$freeQty = (float) price2num(GETPOST('free_qty', 'alphanohtml'));
	$freeAmount = (float) price2num(GETPOST('free_amount', 'alphanohtml'));
	if ($freeQty > 0 && $freeAmount > 0) {
		$freeLabel = GETPOST('free_label', 'alphanohtml');
		$lines[] = array(0, $langs->transnoentitiesnoconv('DepositReturnOf', $freeLabel !== '' ? $freeLabel : $langs->transnoentitiesnoconv('Bottles')), $freeAmount, $freeQty);
	}
	if (empty($lines)) {
		setEventMessages($langs->trans('NoQuantityEntered'), null, 'warnings');
	} elseif ($action == 'todraft') {
		// Deduct directly on the most recent draft standard invoice of the customer
		$sqld = "SELECT rowid FROM ".MAIN_DB_PREFIX."facture";
		$sqld .= " WHERE fk_soc = ".((int) $socid)." AND fk_statut = 0 AND type = 0 AND entity IN (".getEntity('invoice').")";
		$sqld .= " ORDER BY rowid DESC";
		$sqld .= $db->plimit(1);
		$resd = $db->query($sqld);
		$draft = $resd ? $db->fetch_object($resd) : null;
		if (!$draft) {
			setEventMessages($langs->trans('NoDraftInvoice'), null, 'warnings');
		} else {
			$invoice = new Facture($db);
			$invoice->fetch((int) $draft->rowid);
			$db->begin();
			$error = false;
			foreach ($lines as $l) {
				// Negative price, positive quantity, no marker (never resynchronised)
				if ($invoice->addline($l[1], -$l[2], $l[3], $vat, 0, 0, $l[0], 0, '', '', 0, 0, 0, 'HT', 0, 1, -1, 0) < 0) {
					$error = true;
					break;
				}
			}
			if ($error) {
				$db->rollback();
				setEventMessages($invoice->error, $invoice->errors, 'errors');
			} else {
				$db->commit();
				setEventMessages($langs->trans('DepositAppliedOnInvoice', $invoice->ref), null, 'mesgs');
				header('Location: '.DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $invoice->id));
				exit;
			}
		}
	} else {
		$db->begin();
		$invoice = new Facture($db);
		$invoice->socid = $socid;
		$invoice->type = Facture::TYPE_CREDIT_NOTE;
		$invoice->date = dol_now();
		$invoice->cond_reglement_id = $soc->cond_reglement_id;
		$invoice->mode_reglement_id = $soc->mode_reglement_id;
		$invoice->note_private = $langs->transnoentitiesnoconv('DepositReturnNote');
		$id = $invoice->create($user);
		$error = ($id <= 0);
		if (!$error) {
			foreach ($lines as $l) {
				// Credit note: negative price, positive quantity, no marker (never resynchronised)
				if ($invoice->addline($l[1], -$l[2], $l[3], $vat, 0, 0, $l[0], 0, '', '', 0, 0, 0, 'HT', 0, 1, -1, 0) < 0) {
					$error = true;
					break;
				}
			}
		}
		if ($error) {
			$db->rollback();
			setEventMessages($invoice->error, $invoice->errors, 'errors');
		} else {
			$db->commit();
			header('Location: '.DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $id));
			exit;
		}
	}
}

/*
 * View
 */
llxHeader('', $langs->trans('DepositReturn'));
print load_fiche_titre($langs->trans('DepositReturn'), '', 'fa-recycle');
$form = new Form($db);

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print $langs->trans('Customer').' : ';
print $form->select_company($socid, 'socid', '', 'SelectThirdParty', 0, 0, array(), 0, 'minwidth300');
print '<br><br><div class="div-table-responsive-no-min"><table class="noborder">';
print '<tr class="liste_titre"><td>'.$langs->trans('DepositCategory').'</td><td class="right">'.$langs->trans('DepositPerUnit').'</td><td class="right">'.$langs->trans('QuantityReturned').'</td></tr>';
foreach ($cats as $c) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($c->label).'</td>';
	print '<td class="right">'.price($c->amount).'</td>';
	print '<td class="right"><input type="text" size="5" name="qty_'.((int) $c->rowid).'" value="'.dol_escape_htmltag(GETPOST('qty_'.((int) $c->rowid), 'alphanohtml')).'"></td></tr>';
}
print '<tr class="oddeven"><td>'.$langs->trans('Other').' : <input type="text" name="free_label" placeholder="'.dol_escape_htmltag($langs->trans('Label')).'"></td>';
print '<td class="right"><input type="text" size="6" name="free_amount" placeholder="'.dol_escape_htmltag($langs->trans('Amount')).'"></td>';
print '<td class="right"><input type="text" size="5" name="free_qty"></td></tr>';
print '</table></div><br>';
print '<button type="submit" name="action" value="todraft" class="button button-save">'.dol_escape_htmltag($langs->trans('DeductOnDraftInvoice')).'</button> ';
print '<button type="submit" name="action" value="create" class="button">'.dol_escape_htmltag($langs->trans('CreateCreditNoteDraft')).'</button>';
print '</form>';
print '<br><span class="opacitymedium">'.$langs->trans('DepositReturnHelp').'</span><br>';
print '<span class="opacitymedium">'.$langs->trans('DeductOnDraftInvoiceHelp').'</span>';

llxFooter();
$db->close();
