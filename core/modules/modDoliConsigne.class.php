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
 * \defgroup   doliconsigne     Module DoliConsigne
 * \brief      Deposit (consigne) on wine bottles
 * \file       core/modules/modDoliConsigne.class.php
 * \ingroup    doliconsigne
 * \brief      Description and activation file for the module DoliConsigne
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class for module DoliConsigne
 */
class modDoliConsigne extends DolibarrModules
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->numero = 500210;
		$this->rights_class = 'doliconsigne';
		$this->family = 'financial';
		$this->module_position = '60';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'DoliConsigneDesc';
		$this->descriptionlong = 'DoliConsigneDescLong';
		$this->version = '2.1.8';
		$this->const_name = 'MAIN_MODULE_'.dol_strtoupper($this->name);
		$this->picto = 'fa-recycle';
		$this->editor_name = 'jazzmasterdonkey';
		$this->editor_url = 'https://github.com/jazzmasterdonkey/DoliConsigne';
		// Read when the user clicks on "check for updates" in the module list. The file is attached to each release by the workflow.
		$this->url_last_version = 'https://github.com/jazzmasterdonkey/DoliConsigne/releases/latest/download/version.txt';

		$this->module_parts = array(
			'triggers' => 1,
			'hooks' => array('pdfgeneration', 'expeditioncard', 'invoicecard', 'takeposfrontend', 'takeposinvoice'),
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@doliconsigne');
		$this->hidden = false;
		$this->depends = array('modFacture');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('doliconsigne@doliconsigne');
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(20, 0);
		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		$this->const = array(
			1 => array('DOLICONSIGNE_AUTO', 'chaine', '1', 'Automatic deposit line', 0, 'current', 0),
			2 => array('DOLICONSIGNE_WITH_VAT', 'chaine', '0', 'Deposit subject to VAT (1) or not (0)', 0, 'current', 0),
			3 => array('DOLICONSIGNE_VAT_RATE', 'chaine', '8.1', 'VAT rate when deposit is subject to VAT', 0, 'current', 0),
			4 => array('DOLICONSIGNE_BL_ZONE', 'chaine', '1', 'Deposit zone on delivery notes', 0, 'current', 0),
			5 => array('DOLICONSIGNE_BL_MODE', 'chaine', 'overlay', 'Deposit zone placement: overlay or newpage', 0, 'current', 0),
			6 => array('DOLICONSIGNE_BL_BOTTOM', 'chaine', '60', 'Deposit zone: distance from page bottom (mm)', 0, 'current', 0),
			7 => array('DOLICONSIGNE_BL_HEIGHT', 'chaine', '26', 'Deposit zone minimum height (mm)', 0, 'current', 0),
			8 => array('DOLICONSIGNE_POS_ALL', 'chaine', '1', 'TakePOS: deposit on every sale', 0, 'current', 0),
		);

		// Dictionary of the deposit categories (Home - Setup - Dictionaries)
		$this->dictionaries = array(
			'langs' => 'doliconsigne@doliconsigne',
			'tabname' => array(MAIN_DB_PREFIX.'c_doliconsigne_category'),
			'tablib' => array('DepositCategories'),
			'tabsql' => array('SELECT f.rowid as rowid, f.code, f.label, f.amount, f.active FROM '.MAIN_DB_PREFIX.'c_doliconsigne_category as f'),
			'tabsqlsort' => array('amount ASC, label ASC'),
			'tabfield' => array('code,label,amount'),
			'tabfieldvalue' => array('code,label,amount'),
			'tabfieldinsert' => array('code,label,amount'),
			'tabrowid' => array('rowid'),
			'tabcond' => array(isModEnabled('doliconsigne')),
		);

		$this->tabs = array();
		$this->boxes = array();
		$this->cronjobs = array();

		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero * 10 + 1;
		$this->rights[$r][1] = 'ReadDepositBalance';
		$this->rights[$r][4] = 'lire';
		$this->rights[$r][5] = '';
		$r++;
		$this->rights[$r][0] = $this->numero * 10 + 2;
		$this->rights[$r][1] = 'CreateDepositReturn';
		$this->rights[$r][4] = 'creer';
		$this->rights[$r][5] = '';

		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=billing',
			'type' => 'left',
			'titre' => 'DoliConsigne',
			'prefix' => img_picto('', $this->picto, 'class="paddingright pictofixedwidth"'),
			'mainmenu' => 'billing',
			'leftmenu' => 'doliconsigne',
			'url' => '/doliconsigne/balance.php',
			'langs' => 'doliconsigne@doliconsigne',
			'position' => 1100 + $r,
			'enabled' => 'isModEnabled("doliconsigne")',
			'perms' => '$user->hasRight("doliconsigne", "lire")',
			'target' => '',
			'user' => 2,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=billing,fk_leftmenu=doliconsigne',
			'type' => 'left',
			'titre' => 'DepositBalance',
			'mainmenu' => 'billing',
			'leftmenu' => 'doliconsigne_balance',
			'url' => '/doliconsigne/balance.php',
			'langs' => 'doliconsigne@doliconsigne',
			'position' => 1100 + $r,
			'enabled' => 'isModEnabled("doliconsigne")',
			'perms' => '$user->hasRight("doliconsigne", "lire")',
			'target' => '',
			'user' => 2,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=billing,fk_leftmenu=doliconsigne',
			'type' => 'left',
			'titre' => 'DepositReturn',
			'mainmenu' => 'billing',
			'leftmenu' => 'doliconsigne_return',
			'url' => '/doliconsigne/return.php',
			'langs' => 'doliconsigne@doliconsigne',
			'position' => 1100 + $r,
			'enabled' => 'isModEnabled("doliconsigne")',
			'perms' => '$user->hasRight("doliconsigne", "creer")',
			'target' => '',
			'user' => 2,
		);
	}

	/**
	 * Function called when module is enabled. Creates the product extrafield.
	 *
	 * @param  string $options Options when enabling module ('', 'noboxes')
	 * @return int             1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $langs;
		// Tables: deposit categories (dictionary) and bottles returned
		$result = $this->_load_tables('/doliconsigne/sql/');
		if ($result < 0) {
			return -1;
		}
		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		$extrafields->fetch_name_optionals_label('product');
		if (empty($extrafields->attributes['product']['label']['consigne_categorie'])) {
			$extrafields->addExtraField('consigne_categorie', 'DepositCategory', 'sellist', 400, '', 'product', 0, 0, '', array('options' => array('c_doliconsigne_category:label:rowid::(active:=:1)' => null)), 1, '', '1', 'DepositCategoryHelp', '', '', 'doliconsigne@doliconsigne');
		}
		$extrafields->fetch_name_optionals_label('societe');
		if (empty($extrafields->attributes['societe']['label']['doliconsigne_actif'])) {
			$extrafields->addExtraField('doliconsigne_actif', 'ThirdPartyDepositActive', 'boolean', 400, '', 'societe', 0, 0, '1', '', 1, '', '1', 'ThirdPartyDepositActiveHelp', '', '', 'doliconsigne@doliconsigne');
		}
		$this->migrateFromAmounts();
		// The 1.x field is obsolete: keep its data but never show it
		$this->db->query("UPDATE ".MAIN_DB_PREFIX."extrafields SET list = '0' WHERE name = 'consigne_montant' AND elementtype = 'product'");
		return $this->_init(array(), $options);
	}

	/**
	 * Upgrade from 1.x: every distinct amount found on the products (extrafield consigne_montant) becomes a category,
	 * and the products are attached to it. The old extrafield and its data are kept.
	 *
	 * @return void
	 */
	protected function migrateFromAmounts()
	{
		global $langs;
		$langs->load('doliconsigne@doliconsigne');
		$desc = $this->db->DDLDescTable(MAIN_DB_PREFIX.'product_extrafields', 'consigne_montant');
		if (!$desc || $this->db->num_rows($desc) == 0) {
			return;
		}
		$res = $this->db->query("SELECT DISTINCT consigne_montant as amount FROM ".MAIN_DB_PREFIX."product_extrafields WHERE consigne_montant > 0 AND (consigne_categorie IS NULL OR consigne_categorie = '' OR consigne_categorie = 0)");
		$amounts = array();
		while ($res && ($o = $this->db->fetch_object($res))) {
			$amounts[] = (float) $o->amount;
		}
		foreach ($amounts as $amount) {
			$code = 'C'.str_pad((string) round($amount * 100), 3, '0', STR_PAD_LEFT);
			$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_doliconsigne_category WHERE code = '".$this->db->escape($code)."'");
			$row = $r ? $this->db->fetch_object($r) : null;
			if ($row) {
				$cid = (int) $row->rowid;
			} else {
				$label = $langs->transnoentitiesnoconv('DepositCategoryDefaultLabel', price2num($amount, 2));
				$this->db->query("INSERT INTO ".MAIN_DB_PREFIX."c_doliconsigne_category (code, label, amount, active) VALUES ('".$this->db->escape($code)."', '".$this->db->escape($label)."', ".((float) $amount).", 1)");
				$cid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'c_doliconsigne_category');
			}
			if ($cid > 0) {
				$this->db->query("UPDATE ".MAIN_DB_PREFIX."product_extrafields SET consigne_categorie = ".((int) $cid)." WHERE consigne_montant = ".((float) $amount)." AND (consigne_categorie IS NULL OR consigne_categorie = '' OR consigne_categorie = 0)");
			}
		}
	}

	/**
	 * Function called when module is disabled. The extrafield and its data are kept.
	 *
	 * @param  string $options Options when disabling module ('', 'noboxes')
	 * @return int             1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
