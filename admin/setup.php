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
 * \file       admin/setup.php
 * \ingroup    doliconsigne
 * \brief      Setup page of the module DoliConsigne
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
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array('admin', 'doliconsigne@doliconsigne'));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');

/*
 * Actions
 */
if ($action == 'save') {
	$error = 0;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_AUTO', GETPOSTINT('auto') ? 1 : 0, 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_WITH_VAT', GETPOSTINT('with_vat') ? 1 : 0, 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_VAT_RATE', price2num(GETPOST('vat_rate', 'alphanohtml')), 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_BL_ZONE', GETPOSTINT('bl_zone') ? 1 : 0, 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$mode = GETPOST('bl_mode', 'aZ09') == 'newpage' ? 'newpage' : 'overlay';
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_BL_MODE', $mode, 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_BL_BOTTOM', max(0, (float) price2num(GETPOST('bl_bottom', 'alphanohtml'))), 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_BL_HEIGHT', max(15, (float) price2num(GETPOST('bl_height', 'alphanohtml'))), 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_BL_COPY_WORD', trim(GETPOST('bl_copy_word', 'alphanohtml')), 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_ACCOUNT', trim(GETPOST('account', 'alphanohtml')), 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'DOLICONSIGNE_POS_ALL', GETPOSTINT('pos_all') ? 1 : 0, 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	if ($error) {
		setEventMessages($langs->trans('Error'), null, 'errors');
	} else {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action == 'enableall') {
	// Switch the deposit on for every existing third party that has no value yet
	$db->begin();
	$ok = $db->query("UPDATE ".MAIN_DB_PREFIX."societe_extrafields SET doliconsigne_actif = 1 WHERE doliconsigne_actif IS NULL AND fk_object IN (SELECT s.rowid FROM ".MAIN_DB_PREFIX."societe as s WHERE s.entity IN (".getEntity('societe')."))");
	if ($ok) {
		$ok = $db->query("INSERT INTO ".MAIN_DB_PREFIX."societe_extrafields (fk_object, doliconsigne_actif) SELECT s.rowid, 1 FROM ".MAIN_DB_PREFIX."societe as s LEFT JOIN ".MAIN_DB_PREFIX."societe_extrafields as e ON e.fk_object = s.rowid WHERE e.rowid IS NULL AND s.client IN (1, 2, 3) AND s.entity IN (".getEntity('societe').")");
	}
	if ($ok) {
		$db->commit();
		setEventMessages($langs->trans('DepositEnabledForAll'), null, 'mesgs');
	} else {
		$db->rollback();
		setEventMessages($db->lasterror(), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action == 'createproducts') {
	// Create the deposit and return products of every category
	foreach (doliconsigneCategories($db) as $c) {
		doliconsigneEnsureProducts($db, $user, $c->rowid);
	}
	setEventMessages($langs->trans('DepositProductsCreated'), null, 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

/*
 * View
 */
llxHeader('', $langs->trans('DoliConsigneSetup'));
$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('DoliConsigneSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(doliconsigneAdminPrepareHead(), 'settings', $langs->trans('DoliConsigne'), -1, 'fa-recycle');

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('AutoDepositLine').'<br><span class="opacitymedium">'.$langs->trans('AutoDepositLineHelp').'</span></td>';
print '<td><input type="checkbox" name="auto" value="1"'.(getDolGlobalInt('DOLICONSIGNE_AUTO') ? ' checked' : '').'></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('DepositWithVat').'<br><span class="opacitymedium">'.$langs->trans('DepositWithVatHelp').'</span></td>';
print '<td><input type="checkbox" name="with_vat" value="1"'.(getDolGlobalInt('DOLICONSIGNE_WITH_VAT') ? ' checked' : '').'></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('DepositVatRate').'</td>';
print '<td><input type="text" name="vat_rate" size="6" value="'.dol_escape_htmltag(getDolGlobalString('DOLICONSIGNE_VAT_RATE', '8.1')).'"> %</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('DepositAccount').'<br><span class="opacitymedium">'.$langs->trans('DepositAccountHelp').'</span></td>';
print '<td><input type="text" name="account" size="12" value="'.dol_escape_htmltag(getDolGlobalString('DOLICONSIGNE_ACCOUNT')).'"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('DepositPosAll').'<br><span class="opacitymedium">'.$langs->trans('DepositPosAllHelp').'</span></td>';
print '<td><input type="checkbox" name="pos_all" value="1"'.(getDolGlobalInt('DOLICONSIGNE_POS_ALL', 1) ? ' checked' : '').'></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BlZone').'<br><span class="opacitymedium">'.$langs->trans('BlZoneHelp').'</span></td>';
print '<td><input type="checkbox" name="bl_zone" value="1"'.(getDolGlobalInt('DOLICONSIGNE_BL_ZONE') ? ' checked' : '').'></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BlMode').'</td><td><select name="bl_mode">';
$curmode = getDolGlobalString('DOLICONSIGNE_BL_MODE', 'overlay');
print '<option value="overlay"'.($curmode != 'newpage' ? ' selected' : '').'>'.$langs->trans('BlModeOverlay').'</option>';
print '<option value="newpage"'.($curmode == 'newpage' ? ' selected' : '').'>'.$langs->trans('BlModeNewPage').'</option>';
print '</select></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BlBottom').'</td><td><input type="text" name="bl_bottom" size="5" value="'.dol_escape_htmltag(getDolGlobalString('DOLICONSIGNE_BL_BOTTOM', '60')).'"> mm</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BlHeight').'</td><td><input type="text" name="bl_height" size="5" value="'.dol_escape_htmltag(getDolGlobalString('DOLICONSIGNE_BL_HEIGHT', '26')).'"> mm</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BlCopyWord').'<br><span class="opacitymedium">'.$langs->trans('BlCopyWordHelp').'</span></td><td><input type="text" name="bl_copy_word" size="12" value="'.dol_escape_htmltag(getDolGlobalString('DOLICONSIGNE_BL_COPY_WORD', 'COPIE')).'"></td></tr>';
print '</table>';
print '<div class="center"><br><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"></div>';
print '</form><br>';

$cats = doliconsigneCategories($db);
print '<div class="info">'.$langs->trans('DepositCategoriesInfo', '<a href="'.DOL_URL_ROOT.'/admin/dict.php">'.$langs->trans('DepositCategories').'</a>').'</div><br>';
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('Code').'</td><td>'.$langs->trans('Label').'</td><td class="right">'.$langs->trans('DepositPerUnit').'</td><td>'.$langs->trans('DepositProducts').'</td></tr>';
$missing = 0;
foreach ($cats as $c) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($c->code).'</td><td>'.dol_escape_htmltag($c->label).($c->active ? '' : ' ('.$langs->trans('Disabled').')').'</td><td class="right">'.price($c->amount).'</td>';
	if ($c->fk_product > 0 && $c->fk_product_return > 0) {
		print '<td>#'.$c->fk_product.' / #'.$c->fk_product_return.'</td>';
	} else {
		$missing++;
		print '<td class="opacitymedium">'.$langs->trans('DepositProductsToCreate').'</td>';
	}
	print '</tr>';
}
if (empty($cats)) {
	print '<tr class="oddeven"><td colspan="4" class="opacitymedium">'.$langs->trans('DepositNoCategory').'</td></tr>';
}
print '</table><br>';
if ($missing) {
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="createproducts">';
	print '<div class="warning">'.$langs->trans('DepositProductsMissing').' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('CreateDepositProducts')).'"></div></form>';
}
print '<br><form method="POST" action="'.$_SERVER['PHP_SELF'].'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="enableall">';
print '<div class="info">'.$langs->trans('EnableAllHelp').' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('EnableAllButton')).'"></div></form>';

print dol_get_fiche_end();
llxFooter();
$db->close();
