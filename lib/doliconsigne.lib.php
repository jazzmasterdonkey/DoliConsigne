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
 * \file       lib/doliconsigne.lib.php
 * \ingroup    doliconsigne
 * \brief      Library of the module DoliConsigne
 */

/** special_code marking the deposit lines managed automatically by the module */
define('DOLICONSIGNE_MARK', 500210);
/** special_code marking the "deposit returned" line created from the delivery notes */
define('DOLICONSIGNE_MARK_RETURN', 500211);

/**
 * Id of the legacy deposit product (versions 1.x): only used to recognise old lines.
 *
 * @return int
 */
function doliconsigneProductId()
{
	return (int) getDolGlobalInt('DOLICONSIGNE_PRODUCT_ID');
}

/**
 * Id of the legacy "deposit returned" service (versions 1.x): only used to recognise old lines.
 *
 * @return int
 */
function doliconsigneReturnProductId()
{
	return (int) getDolGlobalInt('DOLICONSIGNE_RETURN_PRODUCT_ID');
}

/**
 * VAT rate applied to the deposit: 0 when not subject to VAT.
 *
 * @return float
 */
function doliconsigneVatRate()
{
	if (!getDolGlobalInt('DOLICONSIGNE_WITH_VAT')) {
		return 0.0;
	}
	return (float) price2num(getDolGlobalString('DOLICONSIGNE_VAT_RATE', '8.1'));
}

/**
 * Table definition for a document type.
 *
 * @param  string $type 'facture' or 'commande'
 * @return array|null
 */
function doliconsigneDocDef($type)
{
	if ($type == 'facture') {
		return array('det' => 'facturedet', 'fk' => 'fk_facture', 'head' => 'facture', 'stat' => 'fk_statut');
	}
	if ($type == 'commande') {
		return array('det' => 'commandedet', 'fk' => 'fk_commande', 'head' => 'commande', 'stat' => 'fk_statut');
	}
	return null;
}

/**
 * Label given to the "return" product of a category.
 *
 * @param  string $label Category label
 * @return string
 */
function doliconsigneReturnLabel($label)
{
	global $langs;
	$langs->load('doliconsigne@doliconsigne');
	$l = (string) $label;
	if ($l !== '') {
		$l = dol_strtolower(dol_substr($l, 0, 1)).dol_substr($l, 1);
	}
	return $langs->transnoentitiesnoconv('DepositReturnProductLabel', $l);
}

/**
 * Deposit categories (dictionary), with the id of their deposit and return products.
 * The labels of the products follow the label of the category.
 *
 * @param  DoliDB $db    Database handler
 * @param  bool   $reset Reload from the database
 * @return array         catid => object(rowid, code, label, amount (float), fk_product, fk_product_return, active)
 */
function doliconsigneCategories($db, $reset = false)
{
	static $cache = null;
	if ($cache !== null && !$reset) {
		return $cache;
	}
	$cache = array();
	$sql = "SELECT c.rowid, c.code, c.label, c.amount, c.fk_product, c.fk_product_return, c.active, p1.label as plabel, p2.label as rlabel";
	$sql .= " FROM ".MAIN_DB_PREFIX."c_doliconsigne_category as c";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product as p1 ON p1.rowid = c.fk_product";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product as p2 ON p2.rowid = c.fk_product_return";
	$sql .= " ORDER BY c.amount, c.label";
	$res = $db->query($sql);
	while ($res && ($o = $db->fetch_object($res))) {
		$o->amount = (float) price2num($o->amount);
		$o->rowid = (int) $o->rowid;
		$o->fk_product = (int) $o->fk_product;
		$o->fk_product_return = (int) $o->fk_product_return;
		// The product label follows the category label
		if ($o->fk_product > 0 && $o->plabel !== null && $o->plabel !== $o->label) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."product SET label = '".$db->escape($o->label)."' WHERE rowid = ".((int) $o->fk_product));
		}
		if ($o->fk_product_return > 0 && $o->rlabel !== null && $o->rlabel !== doliconsigneReturnLabel($o->label)) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."product SET label = '".$db->escape(doliconsigneReturnLabel($o->label))."' WHERE rowid = ".((int) $o->fk_product_return));
		}
		$cache[$o->rowid] = $o;
	}
	return $cache;
}

/**
 * Create the deposit and return products of a category when they do not exist yet.
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user Current user
 * @param  int    $catid Category id
 * @return object|null  The category (refreshed), null if unknown
 */
function doliconsigneEnsureProducts($db, $user, $catid)
{
	$cats = doliconsigneCategories($db);
	if (empty($cats[$catid])) {
		return null;
	}
	$cat = $cats[$catid];
	if ($cat->fk_product > 0 && $cat->fk_product_return > 0) {
		return $cat;
	}
	require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
	$specs = array(
		'fk_product' => array('CONSIGNE-'.$cat->code, $cat->label),
		'fk_product_return' => array('CONSIGNE-'.$cat->code.'-R', doliconsigneReturnLabel($cat->label)),
	);
	foreach ($specs as $col => $spec) {
		if ($cat->$col > 0) {
			continue;
		}
		$product = new Product($db);
		$product->ref = $spec[0];
		$product->label = $spec[1];
		$product->type = Product::TYPE_SERVICE;
		$product->status = 1;
		$product->status_buy = 0;
		$product->price_base_type = 'HT';
		$product->price = $cat->amount;
		$product->tva_tx = doliconsigneVatRate();
		if (getDolGlobalString('DOLICONSIGNE_ACCOUNT') !== '') {
			$product->accountancy_code_sell = getDolGlobalString('DOLICONSIGNE_ACCOUNT');
		}
		$id = $product->create($user);
		if ($id <= 0) {
			$again = new Product($db);
			$id = $again->fetch(0, $spec[0]) > 0 ? (int) $again->id : 0; // the reference already exists: reuse it
		}
		if ($id > 0) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."c_doliconsigne_category SET ".$col." = ".((int) $id)." WHERE rowid = ".((int) $catid));
		}
	}
	$cats = doliconsigneCategories($db, true);
	return isset($cats[$catid]) ? $cats[$catid] : null;
}

/**
 * Ids of every product that carries a deposit: the category products and the legacy ones.
 *
 * @param  DoliDB $db Database handler
 * @return int[]
 */
function doliconsigneDepositProductIds($db)
{
	$ids = array();
	foreach (doliconsigneCategories($db) as $c) {
		$ids[] = $c->fk_product;
		$ids[] = $c->fk_product_return;
	}
	$ids[] = doliconsigneProductId();
	$ids[] = doliconsigneReturnProductId();
	return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

/**
 * Tell whether the deposit management is active for a third party (extrafield, opt-in).
 *
 * @param  DoliDB $db    Database handler
 * @param  int    $socid Third party id
 * @return bool
 */
function doliconsigneThirdpartyActive($db, $socid)
{
	if ($socid <= 0) {
		return false;
	}
	$res = $db->query("SELECT doliconsigne_actif FROM ".MAIN_DB_PREFIX."societe_extrafields WHERE fk_object = ".((int) $socid));
	if (!$res || !($o = $db->fetch_object($res))) {
		return false;
	}
	return !empty($o->doliconsigne_actif);
}

/**
 * Deposit delivered by a delivery note, per category, with the bottles returned at delivery.
 *
 * @param  DoliDB $db         Database handler
 * @param  int    $shipmentId Shipment id
 * @return array              Keys: cats (catid => array(label, unit, delivered, returned)), units, amount (delivered), returned (bottles), returned_amount
 */
function doliconsigneShipmentFigures($db, $shipmentId)
{
	$out = array('cats' => array(), 'units' => 0.0, 'amount' => 0.0, 'returned' => 0.0, 'returned_amount' => 0.0);
	$cats = doliconsigneCategories($db);
	$sql = "SELECT pe.consigne_categorie as cat, SUM(ed.qty) as qty";
	$sql .= " FROM ".MAIN_DB_PREFIX."expeditiondet as ed";
	$sql .= " JOIN ".MAIN_DB_PREFIX."commandedet as cd ON cd.rowid = ed.fk_elementdet";
	$sql .= " JOIN ".MAIN_DB_PREFIX."product_extrafields as pe ON pe.fk_object = cd.fk_product";
	$sql .= " WHERE ed.fk_expedition = ".((int) $shipmentId)." AND pe.consigne_categorie > 0";
	$sql .= " GROUP BY pe.consigne_categorie";
	$res = $db->query($sql);
	while ($res && ($o = $db->fetch_object($res))) {
		$cid = (int) $o->cat;
		if (empty($cats[$cid])) {
			continue;
		}
		$out['cats'][$cid] = array('label' => $cats[$cid]->label, 'unit' => $cats[$cid]->amount, 'delivered' => (float) $o->qty, 'returned' => 0.0);
		$out['units'] += (float) $o->qty;
		$out['amount'] += (float) $o->qty * $cats[$cid]->amount;
	}
	$res = $db->query("SELECT fk_category, SUM(qty) as qty FROM ".MAIN_DB_PREFIX."doliconsigne_return WHERE fk_expedition = ".((int) $shipmentId)." GROUP BY fk_category");
	$hasRows = false;
	while ($res && ($o = $db->fetch_object($res))) {
		$hasRows = true;
		$cid = (int) $o->fk_category;
		if (empty($cats[$cid])) {
			continue;
		}
		if (!isset($out['cats'][$cid])) {
			// bottles of a category brought back although none was delivered on this note
			$out['cats'][$cid] = array('label' => $cats[$cid]->label, 'unit' => $cats[$cid]->amount, 'delivered' => 0.0, 'returned' => 0.0);
		}
		$out['cats'][$cid]['returned'] = (float) $o->qty;
	}
	static $legacyColumn = null;
	if ($legacyColumn === null) {
		$d = $db->DDLDescTable(MAIN_DB_PREFIX.'expedition_extrafields', 'consigne_retour');
		$legacyColumn = ($d && $db->num_rows($d) > 0);
	}
	if (!$hasRows && $legacyColumn && count($out['cats']) == 1) {
		// Versions 1.x stored a single number on the shipment: it is attributed to the only category delivered
		$res = $db->query("SELECT consigne_retour FROM ".MAIN_DB_PREFIX."expedition_extrafields WHERE fk_object = ".((int) $shipmentId));
		if ($res && ($o = $db->fetch_object($res)) && (float) $o->consigne_retour > 0) {
			$k = key($out['cats']);
			$out['cats'][$k]['returned'] = (float) $o->consigne_retour;
		}
	}
	foreach ($out['cats'] as $c) {
		$out['returned'] += $c['returned'];
		$out['returned_amount'] += $c['returned'] * $c['unit'];
	}
	return $out;
}

/**
 * Save the bottles returned, per category, for a delivery note or an invoice, then refresh the draft invoices concerned.
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    Current user
 * @param  string $owner   'expedition' or 'facture'
 * @param  int    $ownerId Id of the delivery note or of the invoice
 * @param  array  $qtys    catid => quantity
 * @return int             > 0 if OK, < 0 if KO
 */
function doliconsigneSaveReturns($db, $user, $owner, $ownerId, array $qtys)
{
	$col = ($owner == 'facture') ? 'fk_facture' : 'fk_expedition';
	$db->begin();
	$ok = $db->query("DELETE FROM ".MAIN_DB_PREFIX."doliconsigne_return WHERE ".$col." = ".((int) $ownerId));
	foreach ($qtys as $cid => $q) {
		if (!$ok) {
			break;
		}
		if ((float) $q > 0 && (int) $cid > 0) {
			$ok = $db->query("INSERT INTO ".MAIN_DB_PREFIX."doliconsigne_return (".$col.", fk_category, qty, date_creation, fk_user_creat) VALUES (".((int) $ownerId).", ".((int) $cid).", ".((float) $q).", '".$db->idate(dol_now())."', ".((int) $user->id).")");
		}
	}
	if (!$ok) {
		$db->rollback();
		return -1;
	}
	$db->commit();
	if ($owner == 'facture') {
		doliconsigneSync($db, $user, 'facture', (int) $ownerId);
	} else {
		doliconsigneResyncShipmentInvoices($db, $user, (int) $ownerId);
	}
	return 1;
}

/**
 * Refresh the draft invoices built from the order of a delivery note.
 *
 * @param  DoliDB $db         Database handler
 * @param  User   $user       Current user
 * @param  int    $shipmentId Shipment id
 * @return void
 */
function doliconsigneResyncShipmentInvoices($db, $user, $shipmentId)
{
	$sql = "SELECT DISTINCT i.fk_target as invid";
	$sql .= " FROM ".MAIN_DB_PREFIX."element_element as s";
	$sql .= " JOIN ".MAIN_DB_PREFIX."element_element as i ON i.fk_source = s.fk_source AND i.sourcetype = 'commande' AND i.targettype = 'facture'";
	$sql .= " WHERE s.sourcetype = 'commande' AND s.targettype = 'shipping' AND s.fk_target = ".((int) $shipmentId);
	$resql = $db->query($sql);
	$ids = array();
	while ($resql && ($o = $db->fetch_object($resql))) {
		$ids[] = (int) $o->invid;
	}
	foreach ($ids as $id) {
		doliconsigneSync($db, $user, 'facture', $id);
	}
}

/**
 * Ids of the delivery notes of the orders an invoice was created from.
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $invoiceId Invoice id
 * @return int[]
 */
function doliconsigneInvoiceShipments($db, $invoiceId)
{
	$ids = array();
	$sql = "SELECT DISTINCT s.fk_target as shipid";
	$sql .= " FROM ".MAIN_DB_PREFIX."element_element as o";
	$sql .= " JOIN ".MAIN_DB_PREFIX."element_element as s ON s.fk_source = o.fk_source AND s.sourcetype = 'commande' AND s.targettype = 'shipping'";
	$sql .= " WHERE o.sourcetype = 'commande' AND o.targettype = 'facture' AND o.fk_target = ".((int) $invoiceId);
	$sql .= " ORDER BY s.fk_target";
	$res = $db->query($sql);
	while ($res && ($o = $db->fetch_object($res))) {
		$ids[] = (int) $o->shipid;
	}
	return $ids;
}

/**
 * Bottles brought back directly on an invoice (counter, TakePOS), per category.
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $invoiceId Invoice id
 * @return array             catid => quantity
 */
function doliconsigneInvoiceDirectReturns($db, $invoiceId)
{
	$out = array();
	$res = $db->query("SELECT fk_category, SUM(qty) as qty FROM ".MAIN_DB_PREFIX."doliconsigne_return WHERE fk_facture = ".((int) $invoiceId)." GROUP BY fk_category");
	while ($res && ($o = $db->fetch_object($res))) {
		$out[(int) $o->fk_category] = (float) $o->qty;
	}
	return $out;
}

/**
 * Deposit returned for an invoice, per category: bottles returned at delivery (delivery notes of the orders behind it)
 * plus bottles entered directly on the invoice. Not capped: a customer may bring back more than was delivered.
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $invoiceId Invoice id
 * @return array             catid => quantity (> 0 only)
 */
function doliconsigneInvoiceReturns($db, $invoiceId)
{
	$ret = doliconsigneInvoiceDirectReturns($db, $invoiceId);
	foreach (doliconsigneInvoiceShipments($db, $invoiceId) as $shipid) {
		$f = doliconsigneShipmentFigures($db, $shipid);
		foreach ($f['cats'] as $cid => $c) {
			if ($c['returned'] > 0) {
				$ret[$cid] = (isset($ret[$cid]) ? $ret[$cid] : 0) + $c['returned'];
			}
		}
	}
	foreach ($ret as $cid => $q) {
		if ($q <= 0) {
			unset($ret[$cid]);
		}
	}
	ksort($ret);
	return $ret;
}

/**
 * Compute wanted deposit quantities: category id => cumulated quantity.
 * Pure function (testable outside Dolibarr).
 *
 * @param  array $lines Rows with keys fk_product, qty, special_code, cat (category of the product)
 * @return array
 */
function doliconsigneComputeDesired(array $lines)
{
	$desired = array();
	foreach ($lines as $l) {
		if ((int) $l['fk_product'] <= 0 || in_array((int) $l['special_code'], array(DOLICONSIGNE_MARK, DOLICONSIGNE_MARK_RETURN))) {
			continue;
		}
		$cid = (int) $l['cat'];
		if ($cid <= 0) {
			continue;
		}
		$desired[$cid] = (isset($desired[$cid]) ? $desired[$cid] : 0) + (float) $l['qty'];
	}
	foreach ($desired as $k => $q) {
		if (abs($q) < 0.00001) {
			unset($desired[$k]);
		}
	}
	ksort($desired);
	return $desired;
}

/**
 * Synchronise the deposit lines of a draft document (invoice or order). Idempotent.
 * One line per category (product of the category), plus one negative "returned" line per category on invoices.
 * Nothing is kept when the third party has the deposit management switched off.
 *
 * @param  DoliDB $db           Database handler
 * @param  User   $user         Current user
 * @param  string $type         'facture' or 'commande'
 * @param  int    $docid        Document id
 * @param  int    $ignoreLineId Line being deleted (the trigger runs before the DELETE)
 * @return int                  >= 0 if OK, < 0 if KO
 */
function doliconsigneSync($db, $user, $type, $docid, $ignoreLineId = 0)
{
	global $conf, $langs;
	static $running = false;
	if ($running || !getDolGlobalInt('DOLICONSIGNE_AUTO')) {
		return 0;
	}
	$def = doliconsigneDocDef($type);
	if (!$def || $docid <= 0) {
		return 0;
	}
	$cats = doliconsigneCategories($db);

	$sql = "SELECT ".$def['stat']." as st, fk_soc".($type == 'facture' ? ", type, module_source, fk_facture_source" : "")." FROM ".MAIN_DB_PREFIX.$def['head']." WHERE rowid = ".((int) $docid);
	$res = $db->query($sql);
	if (!$res || !($head = $db->fetch_object($res)) || (int) $head->st !== 0) {
		return 0;
	}
	$isCredit = ($type == 'facture' && (int) $head->type == 2);
	$active = doliconsigneThirdpartyActive($db, (int) $head->fk_soc);
	if (!$active && $type == 'facture' && $head->module_source == 'takepos' && getDolGlobalInt('DOLICONSIGNE_POS_ALL', 1)) {
		$active = true; // TakePOS sales: the deposit applies whatever the (often generic) customer
	}
	// Credit note of an invoice with deposit lines: it gives back what was invoiced, at the price invoiced
	$sourcePrices = array();
	if ($isCredit && (int) $head->fk_facture_source > 0) {
		$sql = "SELECT fk_product, subprice FROM ".MAIN_DB_PREFIX."facturedet WHERE fk_facture = ".((int) $head->fk_facture_source)." AND special_code = ".((int) DOLICONSIGNE_MARK);
		$res = $db->query($sql);
		while ($res && ($o = $db->fetch_object($res))) {
			$sourcePrices[(int) $o->fk_product] = abs((float) $o->subprice);
			$active = true;
		}
	}

	$sql = "SELECT d.rowid, d.fk_product, d.qty, d.special_code, d.subprice, d.description, d.product_type, pe.consigne_categorie as cat";
	$sql .= " FROM ".MAIN_DB_PREFIX.$def['det']." as d";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product_extrafields as pe ON pe.fk_object = d.fk_product";
	$sql .= " WHERE d.".$def['fk']." = ".((int) $docid);
	if ($ignoreLineId > 0) {
		$sql .= " AND d.rowid <> ".((int) $ignoreLineId);
	}
	$sql .= " ORDER BY d.rowid";
	$res = $db->query($sql);
	if (!$res) {
		return 0; // extrafield missing: module not initialised
	}
	$lines = array();
	$existing = array(); // mark|product => line
	$toDelete = array();
	while ($o = $db->fetch_object($res)) {
		$lines[] = array('fk_product' => $o->fk_product, 'qty' => $o->qty, 'special_code' => $o->special_code, 'cat' => $o->cat);
		if (in_array((int) $o->special_code, array(DOLICONSIGNE_MARK, DOLICONSIGNE_MARK_RETURN))) {
			$k = (int) $o->special_code.'|'.(int) $o->fk_product;
			if (isset($existing[$k])) {
				$toDelete[] = (int) $o->rowid; // duplicate (e.g. copied from another document)
			} else {
				$existing[$k] = array('id' => (int) $o->rowid, 'qty' => (float) $o->qty, 'pu' => (float) $o->subprice, 'desc' => (string) $o->description, 'type' => (int) $o->product_type);
			}
		}
	}

	// Wanted lines: mark|product => array(qty, pu)
	$wanted = array();
	if ($active) {
		foreach (doliconsigneComputeDesired($lines) as $cid => $qty) {
			$cat = doliconsigneEnsureProducts($db, $user, $cid);
			if ($cat && $cat->fk_product > 0) {
				$pu = isset($sourcePrices[(int) $cat->fk_product]) ? $sourcePrices[(int) $cat->fk_product] : $cat->amount;
				$wanted[DOLICONSIGNE_MARK.'|'.$cat->fk_product] = array('qty' => $qty, 'pu' => $isCredit ? -$pu : $pu);
			}
		}
		if ($type == 'facture' && (int) $head->type == 0) {
			foreach (doliconsigneInvoiceReturns($db, $docid) as $cid => $qty) {
				$cat = doliconsigneEnsureProducts($db, $user, $cid);
				if ($cat && $cat->fk_product_return > 0 && $cat->amount > 0) {
					$wanted[DOLICONSIGNE_MARK_RETURN.'|'.$cat->fk_product_return] = array('qty' => $qty, 'pu' => -$cat->amount);
				}
			}
		}
	}
	foreach ($existing as $k => $e) {
		if ($isCredit && strpos($k, DOLICONSIGNE_MARK_RETURN.'|') === 0) {
			unset($existing[$k]); // "Returned" line copied from the invoice being cancelled: kept as it is, or the credit note gives back too much
			continue;
		}
		if (!isset($wanted[$k])) {
			$toDelete[] = $e['id'];
			unset($existing[$k]);
		}
	}
	$todo = array();
	foreach ($wanted as $k => $w) {
		$e = isset($existing[$k]) ? $existing[$k] : null;
		if ($e && abs($e['qty'] - $w['qty']) < 0.00001 && abs($e['pu'] - $w['pu']) < 0.00001 && $e['desc'] === '' && $e['type'] === 1) {
			continue;
		}
		list($mark, $prodid) = explode('|', $k);
		$todo[] = array($e ? $e['id'] : 0, $w['pu'], $w['qty'], (int) $mark, (int) $prodid);
	}
	if (empty($todo) && empty($toDelete)) {
		// nothing to change: only the order of the lines may need a fix
		$changed = false;
	} else {
		$changed = true;
	}

	$running = true;
	$db->begin();
	$error = 0;
	if ($changed) {
		if ($type == 'facture') {
			include_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
			$doc = new Facture($db);
		} else {
			include_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
			$doc = new Commande($db);
		}
		if ($doc->fetch($docid) <= 0) {
			$running = false;
			$db->rollback();
			return -1;
		}
		$tva = doliconsigneVatRate();
		foreach ($toDelete as $lid) {
			$r = ($type == 'facture') ? $doc->deleteLine($lid) : $doc->deleteLine($user, $lid);
			if ($r < 0) {
				$error++;
			}
		}
		foreach ($todo as $t) {
			list($lineid, $pu, $qty, $mark, $prodid) = $t;
			// Type 1: the deposit products are services, they must never be offered for shipping
			// Empty description: the document prints the product label alone, on one line
			if ($lineid) {
				if ($type == 'facture') {
					$r = $doc->updateline($lineid, '', $pu, $qty, 0, '', '', $tva, 0, 0, 'HT', 0, 1, 0, 0, null, 0, '', $mark, array(), 100, null, 0, 1);
				} else {
					$r = $doc->updateline($lineid, '', $pu, $qty, 0, $tva, 0, 0, 'HT', 0, '', '', 1, 0, 0, null, 0, '', $mark, array(), null, 0, 1);
				}
			} else {
				if ($type == 'facture') {
					$r = $doc->addline('', $pu, $qty, $tva, 0, 0, $prodid, 0, '', '', 0, 0, 0, 'HT', 0, 1, -1, $mark);
				} else {
					$r = $doc->addline('', $pu, $qty, $tva, 0, 0, $prodid, 0, 0, 0, 'HT', 0, '', '', 1, -1, $mark);
				}
			}
			if ($r < 0) {
				$error++;
			}
		}
	}
	// Keep the deposit lines at the bottom: a product added after them would otherwise stay below them
	if (!$error) {
		doliconsigneKeepAtBottom($db, $def, $docid);
	}
	$running = false;
	if ($error) {
		$db->rollback();
		dol_syslog('doliconsigneSync: error', LOG_ERR);
		return -1;
	}
	$db->commit();
	return 1;
}

/**
 * Move the deposit lines below every other line (the "returned" lines last).
 *
 * @param  DoliDB $db    Database handler
 * @param  array  $def   Table definition (see doliconsigneDocDef)
 * @param  int    $docid Document id
 * @return void
 */
function doliconsigneKeepAtBottom($db, $def, $docid)
{
	$resr = $db->query("SELECT rowid, special_code, rang FROM ".MAIN_DB_PREFIX.$def['det']." WHERE ".$def['fk']." = ".((int) $docid)." ORDER BY rang, rowid");
	if (!$resr) {
		return;
	}
	$maxOther = 0;
	$marked = array();
	while ($o = $db->fetch_object($resr)) {
		if (in_array((int) $o->special_code, array(DOLICONSIGNE_MARK, DOLICONSIGNE_MARK_RETURN))) {
			$marked[] = $o;
		} else {
			$maxOther = max($maxOther, (int) $o->rang);
		}
	}
	$misplaced = false;
	foreach ($marked as $o) {
		if ((int) $o->rang <= $maxOther) {
			$misplaced = true;
		}
	}
	if (!$misplaced) {
		return;
	}
	$delivered = array();
	$returned = array();
	foreach ($marked as $o) {
		if ((int) $o->special_code == DOLICONSIGNE_MARK_RETURN) {
			$returned[] = $o;
		} else {
			$delivered[] = $o;
		}
	}
	$rang = $maxOther;
	foreach (array_merge($delivered, $returned) as $o) {
		$rang++;
		$db->query("UPDATE ".MAIN_DB_PREFIX.$def['det']." SET rang = ".((int) $rang)." WHERE rowid = ".((int) $o->rowid));
	}
}

/**
 * Deposit balance per customer: invoiced minus credited, validated invoices only.
 * Limited to the customers the user may see: an external user sees their own company, a user without
 * the permission to see all third parties sees the customers they are the sales representative of.
 *
 * @param  DoliDB $db    Database handler
 * @param  User   $user  Current user
 * @param  int    $socid Restrict to one third party (0 = all)
 * @return array
 */
function doliconsigneBalances($db, $user, $socid = 0)
{
	$ids = doliconsigneDepositProductIds($db);
	if (empty($ids)) {
		return array();
	}
	// Validated or paid invoices only: an abandoned or replaced one (status 3) no longer counts
	$sql = "SELECT f.fk_soc, s.nom, SUM(CASE WHEN d.total_ht > 0 THEN d.total_ht ELSE 0 END) as facture,";
	$sql .= " SUM(CASE WHEN d.total_ht < 0 THEN -d.total_ht ELSE 0 END) as rembourse, SUM(d.total_ht) as solde";
	$sql .= " FROM ".MAIN_DB_PREFIX."facturedet as d";
	$sql .= " JOIN ".MAIN_DB_PREFIX."facture as f ON f.rowid = d.fk_facture AND f.fk_statut IN (1, 2) AND f.entity IN (".getEntity('invoice').")";
	$sql .= " JOIN ".MAIN_DB_PREFIX."societe as s ON s.rowid = f.fk_soc";
	$sql .= " WHERE d.fk_product IN (".implode(',', array_map('intval', $ids)).")";
	if ($socid > 0) {
		$sql .= " AND f.fk_soc = ".((int) $socid);
	}
	if ($user->socid > 0) {
		$sql .= " AND f.fk_soc = ".((int) $user->socid);
	} elseif (!$user->hasRight('societe', 'client', 'voir')) {
		$userids = getDolGlobalInt('MAIN_SEE_SUBORDINATES') ? $user->getAllChildIds(1) : array($user->id);
		$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".MAIN_DB_PREFIX."societe_commerciaux as sc";
		$sql .= " WHERE sc.fk_soc = f.fk_soc AND sc.fk_user IN (".$db->sanitize(implode(',', $userids))."))";
	}
	$sql .= " GROUP BY f.fk_soc, s.nom ORDER BY solde DESC";
	$out = array();
	$res = $db->query($sql);
	while ($res && ($o = $db->fetch_object($res))) {
		$out[] = $o;
	}
	return $out;
}

/**
 * Tell whether a TakePOS sale ends in a deposit refund: a draft with returned bottles and a negative total, with or without products sold.
 *
 * @param  Facture $invoice Sale
 * @return bool
 */
function doliconsigneIsPosRefund($invoice)
{
	if (!is_object($invoice) || empty($invoice->id) || (int) $invoice->status !== 0 || $invoice->module_source != 'takepos' || $invoice->total_ttc >= 0 || empty($invoice->lines)) {
		return false;
	}
	foreach ($invoice->lines as $line) {
		if ((int) $line->special_code == DOLICONSIGNE_MARK_RETURN) {
			return true;
		}
	}
	return false;
}

/**
 * Take the products sold on a deposit refund out of the stock, with the settings of the terminal.
 * The sale is a credit note: Dolibarr would put these products into the stock instead of taking them out.
 *
 * @param  DoliDB   $db       Database handler
 * @param  User     $user     Current user
 * @param  Facture  $invoice  Validated sale
 * @param  string   $terminal Terminal
 * @param  string[] $errors   Error messages (filled by the function)
 * @return int                > 0 if OK, < 0 if KO
 */
function doliconsignePosRefundStock($db, $user, $invoice, $terminal, array &$errors)
{
	global $langs;
	if (!isModEnabled('stock') || getDolGlobalString('CASHDESK_NO_DECREASE_STOCK'.$terminal) == '1') {
		return 1;
	}
	require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
	$label = 'TakePOS - '.$langs->transnoentitiesnoconv('Invoice').' '.$invoice->ref;
	$code = dol_print_date(dol_now(), 'dayhourlog');
	foreach ($invoice->lines as $line) {
		if ($line->fk_product <= 0 || in_array((int) $line->special_code, array(DOLICONSIGNE_MARK, DOLICONSIGNE_MARK_RETURN))) {
			continue;
		}
		if ((int) $line->product_type != 0 && !getDolGlobalString('STOCK_SUPPORTS_SERVICES')) {
			continue;
		}
		$warehouse = !empty($line->fk_warehouse) ? (int) $line->fk_warehouse : getDolGlobalInt('CASHDESK_ID_WAREHOUSE'.$terminal);
		if ($warehouse <= 0) {
			continue;
		}
		$movement = new MouvementStock($db);
		$movement->setOrigin($invoice->element, $invoice->id);
		$batch = isset($line->batch) ? (string) $line->batch : '';
		if ($movement->livraison($user, $line->fk_product, $warehouse, $line->qty, $line->subprice, $label, '', '', '', $batch, 0, $code) < 0) {
			$errors = array_merge($errors, array($movement->error), $movement->errors);
			return -1;
		}
	}
	return 1;
}

/**
 * Tell whether the cash control of the day is closed for a terminal. Same rule as TakePOS, which blocks the payments since Dolibarr 24.
 *
 * @param  DoliDB $db       Database handler
 * @param  string $terminal Terminal
 * @return bool
 */
function doliconsignePosIsClosed($db, $terminal)
{
	global $conf;
	if ((int) DOL_VERSION < 24) {
		return false;
	}
	$day = dol_getdate(dol_now());
	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."pos_cash_fence";
	$sql .= " WHERE entity = ".((int) $conf->entity)." AND posnumber = ".((int) $terminal)." AND status = 1";
	$sql .= " AND year_close = ".((int) $day['year']);
	$sql .= " AND ((month_close IS NULL AND day_close IS NULL)";
	$sql .= " OR (month_close = ".((int) $day['mon'])." AND day_close IS NULL)";
	$sql .= " OR (month_close = ".((int) $day['mon'])." AND day_close = ".((int) $day['mday'])."))";
	$res = $db->query($sql);
	return ($res && $db->num_rows($res) > 0);
}

/**
 * Validate a deposit refund of TakePOS as a credit note and record the payment to the customer.
 * The credit note is linked to the last invoice of the customer, as TakePOS does, or to none when there is no earlier invoice.
 *
 * @param  DoliDB   $db        Database handler
 * @param  User     $user      Current user
 * @param  int      $invoiceId Sale id
 * @param  string   $terminal  Terminal
 * @param  string   $pay       Payment mode sent by TakePOS (code of the dictionary, 'cash', 'card', 'cheque' or 'delayed')
 * @param  int      $accountId Bank account chosen on the screen (option TAKEPOS_CAN_FORCE_BANK_ACCOUNT_DURING_PAYMENT)
 * @param  string[] $errors    Error messages (filled by the function)
 * @return int                 > 0 if OK, < 0 if KO
 */
function doliconsignePayPosRefund($db, $user, $invoiceId, $terminal, $pay, $accountId, array &$errors)
{
	global $langs;
	require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
	require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
	$aliases = array('cash' => 'LIQ', 'card' => 'CB', 'cheque' => 'CHQ');
	$code = isset($aliases[$pay]) ? $aliases[$pay] : $pay;
	$delayed = ($pay == 'delayed');

	$account = 0;
	$modeId = 0;
	if (!$delayed) {
		if (getDolGlobalString('TAKEPOS_CAN_FORCE_BANK_ACCOUNT_DURING_PAYMENT')) {
			$account = (int) $accountId;
		} else {
			$suffixes = array('LIQ' => 'CASH', 'CHQ' => 'CHEQUE');
			$account = getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_'.(isset($suffixes[$code]) ? $suffixes[$code] : $code).$terminal);
		}
		if ($account <= 0 && isModEnabled('bank')) {
			$errors[] = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('BankAccount'));
			return -1;
		}
		$res = $db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE entity IN (".getEntity('c_paiement').") AND code = '".$db->escape($code)."'");
		$obj = $res ? $db->fetch_object($res) : null;
		if (!$obj) {
			$errors[] = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('PaymentMode'));
			return -1;
		}
		$modeId = (int) $obj->id;
	}

	$invoice = new Facture($db);
	if ($invoice->fetch($invoiceId) <= 0) {
		$errors[] = $invoice->error;
		return -1;
	}
	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE entity IN (".getEntity('invoice').") AND fk_soc = ".((int) $invoice->socid);
	$sql .= " AND type <> ".((int) Facture::TYPE_CREDIT_NOTE)." AND fk_statut >= ".((int) Facture::STATUS_VALIDATED)." ORDER BY rowid DESC";
	$res = $db->query($sql.$db->plimit(1));
	$obj = $res ? $db->fetch_object($res) : null;

	$db->begin();
	$invoice->type = Facture::TYPE_CREDIT_NOTE;
	if ($obj) {
		$invoice->fk_facture_source = (int) $obj->rowid;
	}
	// Validated without warehouse: the stock is moved by doliconsignePosRefundStock()
	$ok = ($invoice->update($user) > 0 && $invoice->validate($user) > 0);
	if (!$ok) {
		$errors = array_merge($errors, array($invoice->error), $invoice->errors);
	} else {
		$ok = (doliconsignePosRefundStock($db, $user, $invoice, $terminal, $errors) > 0);
	}
	if ($ok && !$delayed) {
		$payment = new Paiement($db);
		$payment->datepaye = dol_now();
		$payment->fk_account = $account;
		$payment->amounts = array($invoice->id => (float) price2num($invoice->total_ttc, 'MT'));
		$payment->paiementid = $modeId;
		$payment->paiementcode = $code;
		$payment->num_payment = '';
		$ok = ($payment->create($user) > 0);
		if ($ok && isModEnabled('bank')) {
			$ok = ($payment->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $account, '', '') > 0);
		}
		if (!$ok) {
			$errors = array_merge($errors, array($payment->error), $payment->errors);
		} else {
			$ok = ($invoice->setPaid($user) >= 0 && $invoice->setPaymentMethods($modeId) >= 0);
			if (!$ok) {
				$errors = array_merge($errors, array($invoice->error), $invoice->errors);
			}
		}
	}
	$errors = array_values(array_unique(array_filter($errors)));
	if (!$ok) {
		$db->rollback();
		dol_syslog('doliconsignePayPosRefund: '.implode(', ', $errors), LOG_ERR);
		return -1;
	}
	$db->commit();
	return 1;
}

/**
 * Prepare the tabs of the setup page.
 *
 * @return array
 */
function doliconsigneAdminPrepareHead()
{
	global $conf, $langs;
	$langs->load('doliconsigne@doliconsigne');
	$h = 0;
	$head = array();
	$head[$h][0] = dol_buildpath('/doliconsigne/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('Settings');
	$head[$h][2] = 'settings';
	$h++;
	$head[$h][0] = dol_buildpath('/doliconsigne/admin/about.php', 1);
	$head[$h][1] = $langs->trans('About');
	$head[$h][2] = 'about';
	$h++;
	complete_head_from_modules($conf, $langs, null, $head, $h, 'doliconsigne@doliconsigne');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'doliconsigne@doliconsigne', 'remove');
	return $head;
}
