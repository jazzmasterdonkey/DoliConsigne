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
 * \file       balance.php
 * \ingroup    doliconsigne
 * \brief      Deposit balance per customer
 */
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
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array('companies', 'doliconsigne@doliconsigne'));

if (!isModEnabled('doliconsigne') || !$user->hasRight('doliconsigne', 'lire')) {
	accessforbidden();
}

/*
 * View
 */
llxHeader('', $langs->trans('DepositBalance'));
print load_fiche_titre($langs->trans('DepositBalance'), '', 'fa-recycle');
print '<div class="opacitymedium">'.$langs->trans('DepositBalanceHelp').'</div><br>';

$rows = doliconsigneBalances($db, $user);
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('ThirdParty').'</td><td class="right">'.$langs->trans('DepositInvoiced').'</td>';
print '<td class="right">'.$langs->trans('DepositRefunded').'</td><td class="right">'.$langs->trans('DepositBalanceCol').'</td></tr>';
$total = array(0, 0, 0);
foreach ($rows as $o) {
	$soc = new Societe($db);
	$soc->id = $o->fk_soc;
	$soc->name = $o->nom;
	print '<tr class="oddeven"><td>'.$soc->getNomUrl(1).'</td>';
	print '<td class="right">'.price($o->facture).'</td><td class="right">'.price($o->rembourse).'</td>';
	print '<td class="right"><b>'.price($o->solde).'</b></td></tr>';
	$total[0] += $o->facture;
	$total[1] += $o->rembourse;
	$total[2] += $o->solde;
}
if (empty($rows)) {
	print '<tr class="oddeven"><td colspan="4"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}
print '<tr class="liste_total"><td>'.$langs->trans('Total').'</td><td class="right">'.price($total[0]).'</td>';
print '<td class="right">'.price($total[1]).'</td><td class="right">'.price($total[2]).'</td></tr>';
print '</table></div>';

llxFooter();
$db->close();
