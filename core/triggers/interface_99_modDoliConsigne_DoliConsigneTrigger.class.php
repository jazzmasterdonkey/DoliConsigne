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
 * \file       core/triggers/interface_99_modDoliConsigne_DoliConsigneTrigger.class.php
 * \ingroup    doliconsigne
 * \brief      Trigger keeping the deposit lines of draft invoices and orders up to date
 */
require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';
dol_include_once('/doliconsigne/lib/doliconsigne.lib.php');

/**
 * Trigger class of the module DoliConsigne
 */
class InterfaceDoliConsigneTrigger extends DolibarrTriggers
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->name = preg_replace('/^Interface/i', '', get_class($this));
		$this->family = 'doliconsigne';
		$this->description = 'DoliConsigne triggers';
		$this->version = '2.1.7';
		$this->picto = 'fa-recycle';
	}

	/**
	 * Function called when a Dolibarr business event is done.
	 *
	 * @param  string       $action Event code
	 * @param  CommonObject $object Object concerned (a document line)
	 * @param  User         $user   Current user
	 * @param  Translate    $langs  Translation handler
	 * @param  Conf         $conf   Configuration
	 * @return int                  0 : nothing done, < 0 : KO, > 0 : OK
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('doliconsigne')) {
			return 0;
		}
		$map = array(
			'LINEBILL_INSERT' => array('facture', 'fk_facture', 0),
			'LINEBILL_MODIFY' => array('facture', 'fk_facture', 0),
			'LINEBILL_UPDATE' => array('facture', 'fk_facture', 0),
			'LINEBILL_DELETE' => array('facture', 'fk_facture', 1),
			'LINEORDER_INSERT' => array('commande', 'fk_commande', 0),
			'LINEORDER_MODIFY' => array('commande', 'fk_commande', 0),
			'LINEORDER_UPDATE' => array('commande', 'fk_commande', 0),
			'LINEORDER_DELETE' => array('commande', 'fk_commande', 1),
		);
		if (in_array($action, array('SHIPPING_MODIFY', 'EXPEDITION_MODIFY', 'SHIPPING_VALIDATE', 'SHIPPING_CLOSED'))) {
			// A delivery note changed: refresh the draft invoices built from its order
			doliconsigneResyncShipmentInvoices($this->db, $user, (int) $object->id);
			return 0;
		}
		if (!isset($map[$action])) {
			return 0;
		}
		list($type, $prop, $isDelete) = $map[$action];
		$docid = (int) $object->$prop;
		if ($docid <= 0) {
			return 0;
		}
		// Manual lines of the deposit product (no marker, e.g. deposit return credit notes) are never touched
		if (in_array((int) $object->fk_product, doliconsigneDepositProductIds($this->db)) && !in_array((int) $object->special_code, array(DOLICONSIGNE_MARK, DOLICONSIGNE_MARK_RETURN))) {
			return 0;
		}
		if ($isDelete && $type == 'facture' && (int) $object->special_code == DOLICONSIGNE_MARK_RETURN) {
			// The user removes a "returned" line: forget the bottles entered directly on the invoice for that category,
			// otherwise the synchronisation would create the line again
			foreach (doliconsigneCategories($this->db) as $c) {
				if ($c->fk_product_return > 0 && $c->fk_product_return == (int) $object->fk_product) {
					$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."doliconsigne_return WHERE fk_facture = ".((int) $docid)." AND fk_category = ".((int) $c->rowid));
				}
			}
		}
		doliconsigneSync($this->db, $user, $type, $docid, $isDelete ? (int) $object->id : 0);
		return 0; // a sync error is logged, it never blocks the current line
	}
}
