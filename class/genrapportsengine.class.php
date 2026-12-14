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
 * \file    genrapports/class/genrapportsengine.class.php
 * \brief   Calcul des rapports à partir du grand livre, en lecture seule
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once __DIR__.'/genrapportstemplates.class.php';

/**
 * Calcule un rapport à partir des écritures du grand livre de l'entité courante.
 * Rien n'est écrit en base : ni écriture, ni groupe, ni plan comptable.
 */
class GenRapportsEngine
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $warnings = array();

	/** @var array<int,array<string,mixed>>|null */
	private $legacyArtifacts = null;

	/** @var array{labels:array<string,string>,active:string[]}|null */
	private $chart = null;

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
	 * Compute a report
	 *
	 * @param	string	$report		bilan, compteresult or sig
	 * @param	int		$dateStart	Start date (timestamp, server time zone)
	 * @param	int		$dateEnd	End date (timestamp, server time zone)
	 * @param	string	$detail		no, yes (accounts with a non zero total) or all
	 * @return	array<string,mixed>|false
	 */
	public function compute($report, $dateStart, $dateEnd, $detail = 'no')
	{
		global $langs;

		if (!GenRapportsTemplates::isReport($report)) {
			$this->error = 'Unknown report';
			return false;
		}

		$periods = $this->buildPeriods($dateStart, $dateEnd);
		$nbperiods = count($periods);
		$zeros = array_fill(0, $nbperiods, 0.0);

		$movements = $this->loadMovements($periods);
		if ($movements === false) {
			return false;
		}
		$chart = $this->loadChart();
		if ($chart === false) {
			return false;
		}

		$isbilan = ($report === 'bilan');
		$rules = GenRapportsTemplates::getRules($report);
		$groups = GenRapportsTemplates::getSortedGroups($report);
		$covered = GenRapportsTemplates::$coveredClasses[$report];

		// Attribution des comptes aux groupes
		$assigned = array();
		$signbuckets = array();
		$unclassified = array();
		foreach ($movements as $number => $months) {
			$number = (string) $number;
			$months = $months + $zeros;
			ksort($months);
			if ($isbilan && GenRapportsTemplates::bilanSubledger($number) !== '') {
				continue; // Réparti par compte auxiliaire plus bas
			}
			if ($isbilan) {
				$signrule = GenRapportsTemplates::bilanSignRule($number);
				if ($signrule !== '') {
					$signbuckets[$signrule][$number] = $months;
					continue;
				}
			}
			$group = GenRapportsTemplates::matchGroup($rules, $number);
			if ($group === '') {
				if (in_array(substr($number, 0, 1), $covered, true) && round(array_sum($months), 2) != 0) {
					$unclassified[$number] = array_sum($months);
				}
				continue;
			}
			$assigned[$group][$number] = $months;
		}
		foreach ($signbuckets as $prefix => $accounts) {
			$total = 0;
			foreach ($accounts as $months) {
				$total += array_sum($months);
			}
			$rule = GenRapportsTemplates::$bilanSignRules[$prefix];
			$group = (round($total, 2) < 0) ? $rule['debit'] : $rule['credit'];
			foreach ($accounts as $number => $months) {
				$assigned[$group][(string) $number] = $months;
			}
		}

		// Comptes sans mouvement (détail "tous")
		if ($detail === 'all') {
			foreach ($chart['active'] as $number) {
				if (isset($movements[$number])) {
					continue;
				}
				$group = '';
				if ($isbilan && GenRapportsTemplates::bilanSubledger($number) !== '') {
					continue;
				}
				if ($isbilan && ($signrule = GenRapportsTemplates::bilanSignRule($number)) !== '') {
					$group = GenRapportsTemplates::$bilanSignRules[$signrule]['credit'];
				} else {
					$group = GenRapportsTemplates::matchGroup($rules, $number);
				}
				if ($group !== '' && empty($groups[$group]['formula'])) {
					$assigned[$group][$number] = $zeros;
				}
			}
		}

		// Lignes calculées du bilan : clients/fournisseurs répartis, résultat de la période
		$virtual = array();
		if ($isbilan) {
			$last = $nbperiods - 1;
			foreach (GenRapportsTemplates::$bilanSubledgers as $prefix => $def) {
				$balances = $this->loadSubledgerBalances((string) $prefix, $dateStart, $dateEnd);
				if ($balances === false) {
					return false;
				}
				$debit = 0;
				$credit = 0;
				foreach ($balances as $line) {
					$solde = $line['credit'] - $line['debit'];
					if (round($solde, 2) > 0) {
						$credit += $solde;
					} else {
						$debit -= $solde;
					}
				}
				if (round($debit, 2) != 0) {
					$months = $zeros;
					$months[$last] = -$debit;
					$virtual[$def['debit']][] = array('number' => $prefix, 'label' => $langs->transnoentitiesnoconv($def['label']).' - '.$langs->transnoentitiesnoconv('gr_debit_balances'), 'months' => $months);
				}
				if (round($credit, 2) != 0) {
					$months = $zeros;
					$months[$last] = $credit;
					$virtual[$def['credit']][] = array('number' => $prefix, 'label' => $langs->transnoentitiesnoconv($def['label']).' - '.$langs->transnoentitiesnoconv('gr_credit_balances'), 'months' => $months);
				}
			}

			$result = $this->compute('compteresult', $dateStart, $dateEnd, 'no');
			if ($result === false) {
				return false;
			}
			foreach ($result['rows'] as $row) {
				if ($row['code'] === GenRapportsTemplates::COMPTERESULT_RESULT_GROUP) {
					$virtual[GenRapportsTemplates::BILAN_RESULT_GROUP][] = array('number' => '', 'label' => $langs->transnoentitiesnoconv('gr_result_computed'), 'months' => $row['months']);
				}
			}
		}

		// Montants des groupes de comptes
		$values = array();
		$rows = array();
		foreach ($groups as $code => $group) {
			$code = (string) $code;
			$rows[$code] = array(
				'code' => $code,
				'label' => $langs->transnoentitiesnoconv(GenRapportsTemplates::labelKey($report, $code)),
				'formula' => ($group['formula'] !== ''),
				'invert' => ($isbilan && $group['formula'] === '' && (int) $code < GenRapportsTemplates::BILAN_ASSETS_BELOW),
				'percent' => (!empty(GenRapportsTemplates::$percentGroups[$report]) && in_array($code, GenRapportsTemplates::$percentGroups[$report], true)),
				'total' => 0.0,
				'months' => $zeros,
				'accounts' => array(),
			);
			if ($group['formula'] !== '') {
				continue;
			}
			$months = $zeros;
			$accounts = array();
			if (!empty($assigned[$code])) {
				ksort($assigned[$code], SORT_STRING);
				foreach ($assigned[$code] as $number => $accountmonths) {
					foreach ($accountmonths as $i => $amount) {
						$months[$i] += $amount;
					}
					$total = array_sum($accountmonths);
					if ($detail === 'all' || ($detail === 'yes' && round($total, 2) != 0)) {
						$accounts[] = array(
							'number' => (string) $number,
							'label' => isset($chart['labels'][(string) $number]) ? $chart['labels'][(string) $number] : '',
							'computed' => false,
							'total' => $total,
							'months' => $accountmonths,
						);
					}
				}
			}
			if (!empty($virtual[$code])) {
				foreach ($virtual[$code] as $line) {
					foreach ($line['months'] as $i => $amount) {
						$months[$i] += $amount;
					}
					$total = array_sum($line['months']);
					if ($detail === 'all' || ($detail === 'yes' && round($total, 2) != 0)) {
						$accounts[] = array('number' => $line['number'], 'label' => $line['label'], 'computed' => true, 'total' => $total, 'months' => $line['months']);
					}
				}
			}
			$rows[$code]['months'] = $months;
			$rows[$code]['total'] = array_sum($months);
			$rows[$code]['accounts'] = $accounts;
			$values[$code] = $rows[$code];
		}

		// Groupes calculés, dans l'ordre des positions
		foreach ($groups as $code => $group) {
			$code = (string) $code;
			if ($group['formula'] === '') {
				continue;
			}
			$totals = array();
			foreach ($values as $vcode => $value) {
				$totals[$vcode] = $value['total'];
			}
			$rows[$code]['total'] = $this->evalFormula($group['formula'], $totals);
			foreach (array_keys($zeros) as $i) {
				$monthvalues = array();
				foreach ($values as $vcode => $value) {
					$monthvalues[$vcode] = $value['months'][$i];
				}
				$rows[$code]['months'][$i] = $this->evalFormula($group['formula'], $monthvalues);
			}
			$values[$code] = $rows[$code];
		}

		ksort($unclassified, SORT_STRING);
		$unclassifiedrows = array();
		foreach ($unclassified as $number => $total) {
			$unclassifiedrows[] = array('number' => (string) $number, 'label' => isset($chart['labels'][(string) $number]) ? $chart['labels'][(string) $number] : '', 'total' => $total);
		}

		$gap = null;
		if ($isbilan) {
			$gap = $rows[GenRapportsTemplates::BILAN_TOTAL_ASSETS]['total'] - $rows[GenRapportsTemplates::BILAN_TOTAL_LIABILITIES]['total'];
		}

		return array(
			'report' => $report,
			'date_start' => $dateStart,
			'date_end' => $dateEnd,
			'periods' => $periods,
			'rows' => array_values($rows),
			'unclassified' => $unclassifiedrows,
			'gap' => $gap,
			'legacy' => count($this->getLegacyArtifacts()),
			'generated' => dol_now(),
		);
	}

	/**
	 * Months of the period, the first and last ones cut to the dates
	 *
	 * @param	int		$dateStart	Start date
	 * @param	int		$dateEnd	End date
	 * @return	array<int,array{start:int,end:int,year:int,month:int}>
	 */
	public function buildPeriods($dateStart, $dateEnd)
	{
		$periods = array();
		$year = (int) date('Y', $dateStart);
		$month = (int) date('n', $dateStart);
		$guard = 0;
		while ($guard++ < 24) {
			$monthstart = dol_get_first_day($year, $month, false);
			if ($monthstart > $dateEnd) {
				break;
			}
			$monthend = dol_get_last_day($year, $month, false);
			$periods[] = array(
				'start' => max($dateStart, $monthstart),
				'end' => min($dateEnd, $monthend),
				'year' => $year,
				'month' => $month,
			);
			$month++;
			if ($month > 12) {
				$month = 1;
				$year++;
			}
		}
		return $periods;
	}

	/**
	 * Balance (credit - debit) of each account for each period
	 *
	 * @param	array<int,array{start:int,end:int}>	$periods	Periods
	 * @return	array<string,array<int,float>>|false
	 */
	private function loadMovements($periods)
	{
		global $conf;

		$movements = array();
		foreach ($periods as $i => $period) {
			$sql = "SELECT t.numero_compte, SUM(t.debit) as debit, SUM(t.credit) as credit";
			$sql .= " FROM ".MAIN_DB_PREFIX."accounting_bookkeeping as t";
			$sql .= " WHERE t.entity = ".((int) $conf->entity);
			$sql .= " AND t.doc_date >= '".$this->db->idate($period['start'])."'";
			$sql .= " AND t.doc_date <= '".$this->db->idate($period['end'])."'";
			$sql .= $this->sqlExcludeLegacy();
			$sql .= " GROUP BY t.numero_compte";
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return false;
			}
			while ($obj = $this->db->fetch_object($resql)) {
				$number = trim((string) $obj->numero_compte);
				if ($number === '') {
					continue;
				}
				if (!isset($movements[$number][$i])) {
					$movements[$number][$i] = 0.0;
				}
				$movements[$number][$i] += (float) $obj->credit - (float) $obj->debit;
			}
			$this->db->free($resql);
		}
		return $movements;
	}

	/**
	 * Accounts of the chart of accounts in use
	 *
	 * @return	array{labels:array<string,string>,active:string[]}|false
	 */
	private function loadChart()
	{
		global $conf;

		if ($this->chart !== null) {
			return $this->chart;
		}
		$chart = array('labels' => array(), 'active' => array());
		$sql = "SELECT account_number, label, active FROM ".MAIN_DB_PREFIX."accounting_account";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND fk_pcg_version = '".$this->db->escape(self::chartCode($this->db))."'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return false;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$number = (string) $obj->account_number;
			$chart['labels'][$number] = (string) $obj->label;
			if (!empty($obj->active)) {
				$chart['active'][] = $number;
			}
		}
		$this->db->free($resql);
		$this->chart = $chart;
		return $chart;
	}

	/**
	 * Code of the chart of accounts in use
	 *
	 * @param	DoliDB	$db		Database handler
	 * @return	string
	 */
	public static function chartCode($db)
	{
		$pcgverid = getDolGlobalInt('CHARTOFACCOUNTS');
		$pcgvercode = dol_getIdFromCode($db, (string) $pcgverid, 'accounting_system', 'rowid', 'pcg_version');
		return empty($pcgvercode) ? (string) $pcgverid : (string) $pcgvercode;
	}

	/**
	 * Debit and credit of each subledger account of a collective account
	 *
	 * @param	string	$prefix		Collective account (401, 411...)
	 * @param	int		$dateStart	Start date
	 * @param	int		$dateEnd	End date
	 * @return	array<int,array{account:string,label:string,debit:float,credit:float}>|false
	 */
	public function loadSubledgerBalances($prefix, $dateStart, $dateEnd)
	{
		global $conf;

		$sql = "SELECT t.subledger_account, MAX(t.subledger_label) as subledger_label, SUM(t.debit) as debit, SUM(t.credit) as credit";
		$sql .= " FROM ".MAIN_DB_PREFIX."accounting_bookkeeping as t";
		$sql .= " WHERE t.entity = ".((int) $conf->entity);
		$sql .= " AND t.numero_compte LIKE '".$this->db->escape($this->db->escapeforlike($prefix))."%'";
		$sql .= " AND t.doc_date >= '".$this->db->idate($dateStart)."'";
		$sql .= " AND t.doc_date <= '".$this->db->idate($dateEnd)."'";
		$sql .= $this->sqlExcludeLegacy();
		$sql .= " GROUP BY t.subledger_account";
		$sql .= " ORDER BY t.subledger_account";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return false;
		}
		$lines = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$lines[] = array(
				'account' => (string) $obj->subledger_account,
				'label' => (string) $obj->subledger_label,
				'debit' => (float) $obj->debit,
				'credit' => (float) $obj->credit,
			);
		}
		$this->db->free($resql);
		return $lines;
	}

	/**
	 * Entries written into the ledger by GenRapports 1.x (fake balances of 401/411 and result on 120).
	 * They have no source document, no journal, an account made of 8 or 9 (or 0 for 120) and a label ending with a year.
	 *
	 * @return	array<int,array{rowid:int,doc_date:int,numero_compte:string,label_operation:string,debit:float,credit:float}>
	 */
	public function getLegacyArtifacts()
	{
		global $conf;

		if ($this->legacyArtifacts !== null) {
			return $this->legacyArtifacts;
		}
		$this->legacyArtifacts = array();
		$sql = "SELECT t.rowid, t.doc_date, t.numero_compte, t.label_operation, t.debit, t.credit";
		$sql .= " FROM ".MAIN_DB_PREFIX."accounting_bookkeeping as t";
		$sql .= " WHERE t.entity = ".((int) $conf->entity);
		$sql .= " AND (t.fk_doc = 0 OR t.fk_doc IS NULL)";
		$sql .= " AND (t.code_journal IS NULL OR t.code_journal = '')";
		$sql .= " AND (t.numero_compte LIKE '4018%' OR t.numero_compte LIKE '4019%' OR t.numero_compte LIKE '4118%' OR t.numero_compte LIKE '4119%' OR t.numero_compte LIKE '120%')";
		$sql .= " ORDER BY t.doc_date, t.numero_compte";
		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return $this->legacyArtifacts;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$number = (string) $obj->numero_compte;
			if (!preg_match('/^(401|411)(8+|9+)$|^120+$/', $number) || !preg_match('/\s(19|20)\d\d$/', trim((string) $obj->label_operation))) {
				continue;
			}
			$this->legacyArtifacts[] = array(
				'rowid' => (int) $obj->rowid,
				'doc_date' => $this->db->jdate($obj->doc_date),
				'numero_compte' => $number,
				'label_operation' => (string) $obj->label_operation,
				'debit' => (float) $obj->debit,
				'credit' => (float) $obj->credit,
			);
		}
		$this->db->free($resql);
		return $this->legacyArtifacts;
	}

	/**
	 * SQL filter leaving out the entries written by GenRapports 1.x
	 *
	 * @return	string
	 */
	private function sqlExcludeLegacy()
	{
		$ids = array();
		foreach ($this->getLegacyArtifacts() as $line) {
			$ids[] = (int) $line['rowid'];
		}
		return empty($ids) ? '' : " AND t.rowid NOT IN (".implode(',', $ids).")";
	}

	/**
	 * Evaluate a formula of group codes: numbers, + - * / and parentheses.
	 * A whole number that is the code of a group is replaced by its amount, other numbers are constants.
	 *
	 * @param	string				$formula	Formula, for example "-1*(20+21)+30/2"
	 * @param	array<string,float>	$vars		Amount of each group code
	 * @return	float							Result, 0 if the formula is invalid or divides by zero
	 */
	public function evalFormula($formula, $vars)
	{
		$formula = str_replace(' ', '', (string) $formula);
		if (!preg_match_all('/\d+(?:\.\d+)?|[-+*\/()]/', $formula, $matches) || implode('', $matches[0]) !== $formula) {
			$this->addWarning('Bad formula: '.$formula);
			return 0.0;
		}
		$tokens = $matches[0];
		$pos = 0;
		$result = $this->parseExpression($tokens, $pos, $vars);
		if ($result === null || $pos !== count($tokens)) {
			$this->addWarning('Bad formula: '.$formula);
			return 0.0;
		}
		return $result;
	}

	/**
	 * expression := term (('+'|'-') term)*
	 *
	 * @param	string[]			$tokens		Tokens
	 * @param	int					$pos		Position, moved forward
	 * @param	array<string,float>	$vars		Amounts
	 * @return	float|null
	 */
	private function parseExpression($tokens, &$pos, $vars)
	{
		$value = $this->parseTerm($tokens, $pos, $vars);
		while ($value !== null && isset($tokens[$pos]) && ($tokens[$pos] === '+' || $tokens[$pos] === '-')) {
			$operator = $tokens[$pos++];
			$right = $this->parseTerm($tokens, $pos, $vars);
			if ($right === null) {
				return null;
			}
			$value = ($operator === '+') ? $value + $right : $value - $right;
		}
		return $value;
	}

	/**
	 * term := factor (('*'|'/') factor)*
	 *
	 * @param	string[]			$tokens		Tokens
	 * @param	int					$pos		Position, moved forward
	 * @param	array<string,float>	$vars		Amounts
	 * @return	float|null
	 */
	private function parseTerm($tokens, &$pos, $vars)
	{
		$value = $this->parseFactor($tokens, $pos, $vars);
		while ($value !== null && isset($tokens[$pos]) && ($tokens[$pos] === '*' || $tokens[$pos] === '/')) {
			$operator = $tokens[$pos++];
			$right = $this->parseFactor($tokens, $pos, $vars);
			if ($right === null) {
				return null;
			}
			if ($operator === '*') {
				$value *= $right;
			} else {
				$value = (round($right, 8) == 0) ? 0.0 : $value / $right;
			}
		}
		return $value;
	}

	/**
	 * factor := ('+'|'-') factor | number | '(' expression ')'
	 *
	 * @param	string[]			$tokens		Tokens
	 * @param	int					$pos		Position, moved forward
	 * @param	array<string,float>	$vars		Amounts
	 * @return	float|null
	 */
	private function parseFactor($tokens, &$pos, $vars)
	{
		if (!isset($tokens[$pos])) {
			return null;
		}
		$token = $tokens[$pos++];
		if ($token === '-' || $token === '+') {
			$value = $this->parseFactor($tokens, $pos, $vars);
			return ($value === null) ? null : ($token === '-' ? -$value : $value);
		}
		if ($token === '(') {
			$value = $this->parseExpression($tokens, $pos, $vars);
			if ($value === null || !isset($tokens[$pos]) || $tokens[$pos] !== ')') {
				return null;
			}
			$pos++;
			return $value;
		}
		if (is_numeric($token)) {
			if (ctype_digit($token) && array_key_exists($token, $vars)) {
				return (float) $vars[$token];
			}
			return (float) $token;
		}
		return null;
	}

	/**
	 * Add a warning once
	 *
	 * @param	string	$message	Message
	 * @return	void
	 */
	private function addWarning($message)
	{
		if (!in_array($message, $this->warnings, true)) {
			$this->warnings[] = $message;
		}
	}
}
