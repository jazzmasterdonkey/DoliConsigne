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
 * \file       admin/about.php
 * \ingroup    doliconsigne
 * \brief      About page of the module DoliConsigne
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
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php';
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array('admin', 'doliconsigne@doliconsigne'));

if (!$user->admin) {
	accessforbidden();
}

/*
 * View
 */
llxHeader('', $langs->trans('DoliConsigneAbout'));
$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('DoliConsigneSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(doliconsigneAdminPrepareHead(), 'about', $langs->trans('DoliConsigne'), 0, 'fa-recycle');

// Same order as Dolibarr: README-la_LA.md, README-la.md, then README.md
$readme = dol_buildpath('/doliconsigne/README.md', 0);
foreach (array($langs->defaultlang, dol_substr($langs->defaultlang, 0, 2)) as $code) {
	$translated = dol_buildpath('/doliconsigne/README-'.$code.'.md', 0);
	if (dol_is_file($translated)) {
		$readme = $translated;
		break;
	}
}
if (dol_is_file($readme)) {
	print dolMd2Html(file_get_contents($readme));
}

print dol_get_fiche_end();
llxFooter();
$db->close();
