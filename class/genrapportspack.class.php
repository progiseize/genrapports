<?php
/* Copyright (C) 2022-2026 ProgiSeize <contact@progiseize.fr>
 *
 * This program and files/directory inner it is free software: you can
 * redistribute it and/or modify it under the terms of the
 * GNU Affero General Public License (AGPL) as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU AGPL for more details.
 *
 * You should have received a copy of the GNU AGPL
 * along with this program.  If not, see <https://www.gnu.org/licenses/agpl-3.0.html>.
 */

/**
 * \file    genrapports/class/genrapportspack.class.php
 * \brief   Installation des modèles dans les rapports personnalisés de Dolibarr (25+) et nettoyage de la version 1.x
 */

require_once __DIR__.'/genrapportstemplates.class.php';
require_once __DIR__.'/genrapportsengine.class.php';

/**
 * Pack de modèles : installe le Compte de résultat et les SIG comme rapports personnalisés natifs.
 * Le Bilan n'est pas installé : ses règles (signe des soldes, comptes auxiliaires, résultat) n'existent pas dans Dolibarr.
 */
class GenRapportsPack
{
	/** Rapports installables et code du rapport Dolibarr correspondant */
	const NATIVE_REPORTS = array('compteresult' => 'GRCR', 'sig' => 'GRSIG');

	/** Préfixe des libellés des groupes créés par GenRapports 1.x */
	const LEGACY_GROUP_PREFIX = '| ';

	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Can the templates be installed into the personalized reports of Dolibarr (25+).
	 * Dolibarr 24 has the multi report tables, but its report page still reads the accounts of a group
	 * from accounting_account.fk_accounting_category (fixed in develop by commit 4538a4d7764, not in 24.0.x).
	 *
	 * @return	bool
	 */
	public static function isSupported()
	{
		$version = explode('.', DOL_VERSION);
		return ((int) $version[0] >= 25);
	}

	/**
	 * Does this Dolibarr version have the table of accounts of the multi report system (24+)
	 *
	 * @return	bool
	 */
	public static function hasLinkTable()
	{
		$version = explode('.', DOL_VERSION);
		return ((int) $version[0] >= 24);
	}

	/**
	 * Can groups select their accounts by a range (Dolibarr 25+)
	 *
	 * @return	bool
	 */
	public static function hasRanges()
	{
		require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountancycategory.class.php';
		return method_exists('AccountancyCategory', 'isAccountInRange') && getDolGlobalInt('ACCOUNTING_GROUP_RANGE_AS_RULE', 1);
	}

	/**
	 * Is the multi report system of Dolibarr on
	 *
	 * @return	bool
	 */
	public static function isMultiReportOn()
	{
		return (bool) getDolGlobalInt('ACCOUNTING_ENABLE_MULTI_REPORT');
	}

	/**
	 * Turn on the multi report system. The accounts already set on a group (single report system)
	 * are copied into the table of the multi report system first, so existing reports keep their accounts.
	 *
	 * @return	int		Number of links copied, -1 if error
	 */
	public function enableMultiReport()
	{
		global $conf;

		$this->db->begin();
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."accounting_category_account (fk_accounting_category, fk_accounting_account)";
		$sql .= " SELECT aa.fk_accounting_category, aa.rowid FROM ".MAIN_DB_PREFIX."accounting_account as aa";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."c_accounting_category as c ON c.rowid = aa.fk_accounting_category";
		$sql .= " WHERE aa.entity = ".((int) $conf->entity)." AND aa.fk_accounting_category > 0";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."accounting_category_account as x";
		$sql .= " WHERE x.fk_accounting_category = aa.fk_accounting_category AND x.fk_accounting_account = aa.rowid)";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		$copied = $this->db->affected_rows($resql);
		if (dolibarr_set_const($this->db, 'ACCOUNTING_ENABLE_MULTI_REPORT', '1', 'chaine', 0, '', $conf->entity) < 0) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();
		return (int) $copied;
	}

	/**
	 * State of a native report
	 *
	 * @param	string	$report		compteresult or sig
	 * @return	array{id:int,label:string,groups:int,ranges:int,fixed:int,links:int}|null	Null if not installed
	 */
	public function getStatus($report)
	{
		global $conf;

		$id = $this->getReportId($report);
		if ($id <= 0) {
			return null;
		}
		$status = array('id' => $id, 'label' => '', 'groups' => 0, 'ranges' => 0, 'fixed' => 0, 'links' => 0);
		$resql = $this->db->query("SELECT label FROM ".MAIN_DB_PREFIX."c_accounting_report WHERE rowid = ".((int) $id));
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			$status['label'] = (string) $obj->label;
		}
		$sql = "SELECT c.rowid, c.category_type, c.range_account, (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."accounting_category_account as a WHERE a.fk_accounting_category = c.rowid) as nb";
		$sql .= " FROM ".MAIN_DB_PREFIX."c_accounting_category as c";
		$sql .= " WHERE c.fk_report = ".((int) $id)." AND c.entity = ".((int) $conf->entity);
		$resql = $this->db->query($sql);
		if ($resql) {
			$hasranges = self::hasRanges();
			while ($obj = $this->db->fetch_object($resql)) {
				$status['groups']++;
				$status['links'] += (int) $obj->nb;
				if (!empty($obj->category_type)) {
					continue;
				}
				if ($hasranges && $obj->range_account !== '' && $this->isRangeSyntax((string) $obj->range_account)) {
					$status['ranges']++;
				} else {
					$status['fixed']++;
				}
			}
		}
		return $status;
	}

	/**
	 * Install or reinstall a report: its groups are deleted and created again from the template
	 *
	 * @param	string	$report		compteresult or sig
	 * @return	int					Id of the Dolibarr report, -1 if error
	 */
	public function install($report)
	{
		global $conf, $langs, $mysoc;

		if (!isset(self::NATIVE_REPORTS[$report])) {
			$this->error = 'Unknown report';
			return -1;
		}
		$accounts = $this->loadChartAccounts();
		if ($accounts === false) {
			return -1;
		}

		$this->db->begin();

		$id = $this->getReportId($report);
		if ($id <= 0) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."c_accounting_report (entity, code, label, fk_country, active)";
			$sql .= " VALUES (".((int) $conf->entity).", '".$this->db->escape(self::NATIVE_REPORTS[$report])."', '".$this->db->escape($langs->transnoentitiesnoconv('gr_native_label_'.$report))."', ".((int) $mysoc->country_id).", 1)";
			if (!$this->db->query($sql)) {
				return $this->fail();
			}
			$id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'c_accounting_report');
		} elseif ($this->deleteGroups($id) < 0) {
			return $this->fail();
		}

		$numbers = array_keys($accounts);
		$groupids = array();
		foreach (GenRapportsTemplates::getSortedGroups($report) as $code => $group) {
			$code = (string) $code;
			$isformula = ($group['formula'] !== '');
			$range = $isformula ? '' : GenRapportsTemplates::buildRange($report, $code, $numbers);
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."c_accounting_category (entity, fk_report, code, label, range_account, sens, category_type, formula, position, fk_country, active)";
			$sql .= " VALUES (".((int) $conf->entity).", ".((int) $id).", '".$this->db->escape($code)."'";
			$sql .= ", '".$this->db->escape(dol_trunc($langs->transnoentitiesnoconv(GenRapportsTemplates::labelKey($report, $code)), 250, 'right', 'UTF-8', 1))."'";
			$sql .= ", '".$this->db->escape($range)."', 0, ".($isformula ? 1 : 0).", '".$this->db->escape($group['formula'])."', ".((int) $code).", ".((int) $mysoc->country_id).", 1)";
			if (!$this->db->query($sql)) {
				return $this->fail();
			}
			if (!$isformula) {
				$groupids[$code] = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'c_accounting_category');
			}
		}

		if ($this->insertLinks($report, $groupids, $accounts) < 0) {
			return $this->fail();
		}

		$this->db->commit();
		return $id;
	}

	/**
	 * Link again the accounts of the chart to the groups of an installed report (accounts created since the installation).
	 * Groups, labels and formulas are kept.
	 *
	 * @param	string	$report		compteresult or sig
	 * @return	int					Number of links, -1 if error
	 */
	public function resync($report)
	{
		global $conf;

		$id = $this->getReportId($report);
		if ($id <= 0) {
			$this->error = 'Report not installed';
			return -1;
		}
		$accounts = $this->loadChartAccounts();
		if ($accounts === false) {
			return -1;
		}
		$groupids = array();
		$resql = $this->db->query("SELECT rowid, code FROM ".MAIN_DB_PREFIX."c_accounting_category WHERE fk_report = ".((int) $id)." AND entity = ".((int) $conf->entity)." AND category_type = 0");
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$groupids[(string) $obj->code] = (int) $obj->rowid;
		}

		$this->db->begin();
		if (!empty($groupids) && !$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_category_account WHERE fk_accounting_category IN (".implode(',', array_map('intval', $groupids)).")")) {
			return $this->fail();
		}
		$nb = $this->insertLinks($report, $groupids, $accounts);
		if ($nb < 0) {
			return $this->fail();
		}
		$this->db->commit();
		return $nb;
	}

	/**
	 * Remove an installed report, its groups and their accounts
	 *
	 * @param	string	$report		compteresult or sig
	 * @return	int					1 if OK, 0 if not installed, -1 if error
	 */
	public function uninstall($report)
	{
		$id = $this->getReportId($report);
		if ($id <= 0) {
			return 0;
		}
		$this->db->begin();
		if ($this->deleteGroups($id) < 0 || !$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."c_accounting_report WHERE rowid = ".((int) $id))) {
			return $this->fail();
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Id of the Dolibarr report of a template in the current entity
	 *
	 * @param	string	$report		compteresult or sig
	 * @return	int					Id, 0 if not installed, -1 if error
	 */
	public function getReportId($report)
	{
		global $conf;

		if (!self::isSupported() || !isset(self::NATIVE_REPORTS[$report])) {
			return 0;
		}
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."c_accounting_report";
		$sql .= " WHERE code = '".$this->db->escape(self::NATIVE_REPORTS[$report])."' AND entity = ".((int) $conf->entity);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		return $obj ? (int) $obj->rowid : 0;
	}

	/**
	 * Delete the groups of a report and their links to accounts
	 *
	 * @param	int		$id		Id of the report
	 * @return	int				1 if OK, -1 if error
	 */
	private function deleteGroups($id)
	{
		global $conf;

		$where = " WHERE fk_report = ".((int) $id)." AND entity = ".((int) $conf->entity);
		$sql = "DELETE FROM ".MAIN_DB_PREFIX."accounting_category_account WHERE fk_accounting_category IN (SELECT rowid FROM ".MAIN_DB_PREFIX."c_accounting_category".$where.")";
		if (!$this->db->query($sql) || !$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."c_accounting_category".$where)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Link each account of the chart to its group
	 *
	 * @param	string				$report		Report code
	 * @param	array<string,int>	$groupids	Id of each group of accounts, by code
	 * @param	array<string,int>	$accounts	Id of each account, by number
	 * @return	int								Number of links, -1 if error
	 */
	private function insertLinks($report, $groupids, $accounts)
	{
		$rules = GenRapportsTemplates::getRules($report);
		$values = array();
		foreach ($accounts as $number => $accountid) {
			$code = GenRapportsTemplates::matchGroup($rules, (string) $number);
			if ($code !== '' && isset($groupids[$code])) {
				$values[] = "(".((int) $groupids[$code]).", ".((int) $accountid).")";
			}
		}
		foreach (array_chunk($values, 200) as $chunk) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."accounting_category_account (fk_accounting_category, fk_accounting_account) VALUES ".implode(', ', $chunk);
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}
		return count($values);
	}

	/**
	 * Accounts of the chart of accounts in use
	 *
	 * @return	array<string,int>|false		Id by account number
	 */
	private function loadChartAccounts()
	{
		global $conf;

		$sql = "SELECT rowid, account_number FROM ".MAIN_DB_PREFIX."accounting_account";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND fk_pcg_version = '".$this->db->escape(GenRapportsEngine::chartCode($this->db))."'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return false;
		}
		$accounts = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$accounts[(string) $obj->account_number] = (int) $obj->rowid;
		}
		return $accounts;
	}

	/**
	 * Same check as AccountancyCategory::isValidAccountRange() (Dolibarr 25)
	 *
	 * @param	string	$range	Range
	 * @return	bool
	 */
	private function isRangeSyntax($range)
	{
		$hasinclude = false;
		foreach (explode(',', $range) as $item) {
			if (!preg_match('/^(!?)([0-9A-Za-z]*[0-9][0-9A-Za-z]*)$/', trim($item), $reg)) {
				return false;
			}
			if ($reg[1] === '') {
				$hasinclude = true;
			}
		}
		return $hasinclude;
	}

	/**
	 * Roll back and keep the error
	 *
	 * @return	int		-1
	 */
	private function fail()
	{
		if (empty($this->error)) {
			$this->error = $this->db->lasterror();
		}
		$this->db->rollback();
		return -1;
	}


	// ====================================================================
	// Nettoyage de GenRapports 1.x
	// ====================================================================

	/**
	 * Groups left by GenRapports 1.x in the personalized report (label starting with "| ")
	 *
	 * @return	array<int,array{rowid:int,code:string,label:string}>
	 */
	public function getLegacyGroups()
	{
		global $conf;

		$groups = array();
		$sql = "SELECT rowid, code, label FROM ".MAIN_DB_PREFIX."c_accounting_category";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND label LIKE '".$this->db->escape($this->db->escapeforlike(self::LEGACY_GROUP_PREFIX))."%'";
		$sql .= " ORDER BY position";
		$resql = $this->db->query($sql);
		if ($resql) {
			// GenRapports 1.x used the codes of its templates: other groups are left alone
			$codes = array();
			foreach (GenRapportsTemplates::REPORTS as $report) {
				foreach (array_keys(GenRapportsTemplates::$groups[$report]) as $code) {
					$codes[(string) $code] = 1;
				}
			}
			while ($obj = $this->db->fetch_object($resql)) {
				if (isset($codes[(string) $obj->code])) {
					$groups[] = array('rowid' => (int) $obj->rowid, 'code' => (string) $obj->code, 'label' => (string) $obj->label);
				}
			}
		}
		return $groups;
	}

	/**
	 * Delete the groups left by GenRapports 1.x and detach their accounts
	 *
	 * @return	int		Number of groups deleted, -1 if error
	 */
	public function deleteLegacyGroups()
	{
		global $conf;

		$ids = array();
		foreach ($this->getLegacyGroups() as $group) {
			$ids[] = (int) $group['rowid'];
		}
		if (empty($ids)) {
			return 0;
		}
		$list = implode(',', $ids);
		$this->db->begin();
		if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX."accounting_account SET fk_accounting_category = 0 WHERE entity = ".((int) $conf->entity)." AND fk_accounting_category IN (".$list.")")) {
			return $this->fail();
		}
		if (self::hasLinkTable() && !$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."accounting_category_account WHERE fk_accounting_category IN (".$list.")")) {
			return $this->fail();
		}
		if (!$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."c_accounting_category WHERE entity = ".((int) $conf->entity)." AND rowid IN (".$list.")")) {
			return $this->fail();
		}
		$this->db->commit();
		return count($ids);
	}

	/**
	 * Delete the ledger entries written by GenRapports 1.x
	 *
	 * @return	int		Number of entries deleted, -1 if error
	 */
	public function deleteLegacyEntries()
	{
		global $conf;

		$engine = new GenRapportsEngine($this->db);
		$ids = array();
		foreach ($engine->getLegacyArtifacts() as $line) {
			$ids[] = (int) $line['rowid'];
		}
		if (empty($ids)) {
			return 0;
		}
		$this->db->begin();
		$sql = "DELETE FROM ".MAIN_DB_PREFIX."accounting_bookkeeping WHERE entity = ".((int) $conf->entity)." AND rowid IN (".implode(',', $ids).")";
		if (!$this->db->query($sql)) {
			return $this->fail();
		}
		$this->db->commit();
		return count($ids);
	}

	/**
	 * Directory of the CSV files written by GenRapports 1.x (shared by all entities)
	 *
	 * @return	string
	 */
	public static function legacyExportDir()
	{
		return DOL_DATA_ROOT.'/genrapports';
	}

	/**
	 * Number of CSV files written by GenRapports 1.x
	 *
	 * @return	int
	 */
	public static function countLegacyExports()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$dir = self::legacyExportDir();
		if (!is_dir($dir)) {
			return 0;
		}
		return count(dol_dir_list($dir, 'files', 1));
	}
}
