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
 * \file    genrapports/index.php
 * \brief   Bilan, Compte de résultat et SIG calculés à partir du grand livre (lecture seule)
 */

$res = 0;
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
dol_include_once('/genrapports/lib/genrapports.lib.php');
dol_include_once('/genrapports/class/genrapportsengine.class.php');
dol_include_once('/genrapports/class/genrapportspack.class.php');

$langs->loadLangs(array('genrapports@genrapports', 'accountancy', 'compta'));

// Access control
if (!isModEnabled('genrapports') || !isModEnabled('accounting')) {
	accessforbidden();
}
if ($user->socid > 0 || !genrapportsHasRight('executer')) {
	accessforbidden();
}

/*
 * Parameters
 */

// Les actions commencent par "display" : elles ne font que lire, Dolibarr ne demande pas de jeton en GET
$action = GETPOST('action', 'aZ09');
if (!in_array($action, array('display', 'displaycsv', 'displayaux'), true)) {
	$action = 'display';
}
$report = GETPOST('report', 'aZ09');
if (!GenRapportsTemplates::isReport($report)) {
	$report = 'bilan';
}
$detail = GETPOST('detail', 'aZ09');
if (!in_array($detail, array('no', 'yes', 'all'), true)) {
	$detail = 'yes';
}

/**
 * Date of a date field (YYYY-MM-DD)
 *
 * @param	string	$name	Name of the field
 * @param	bool	$end	End of the day
 * @return	int				Timestamp, 0 if empty or invalid
 */
function genrapportsGetDate($name, $end)
{
	$value = GETPOST($name, 'alphanohtml');
	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $reg) || !checkdate((int) $reg[2], (int) $reg[3], (int) $reg[1])) {
		return 0;
	}
	return (int) dol_mktime($end ? 23 : 0, $end ? 59 : 0, $end ? 59 : 0, (int) $reg[2], (int) $reg[3], (int) $reg[1], 'tzserver');
}

// Raccourcis de période
$fiscalmonth = getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1);
if ($fiscalmonth < 1 || $fiscalmonth > 12) {
	$fiscalmonth = 1;
}
$fiscalyear = (int) date('Y');
if ((int) date('n') < $fiscalmonth) {
	$fiscalyear--;
}
$currentStart = dol_get_first_day($fiscalyear, $fiscalmonth, false);
$previousStart = dol_get_first_day($fiscalyear - 1, $fiscalmonth, false);
$lastmonth = dol_get_prev_month((int) date('n'), (int) date('Y'));
$shortcuts = array(
	'gr_quick_current' => array($currentStart, dol_time_plus_duree($currentStart, 1, 'y') - 1),
	'gr_quick_previous' => array($previousStart, $currentStart - 1),
	'gr_quick_lastmonth' => array(dol_get_first_day($lastmonth['year'], $lastmonth['month'], false), dol_get_last_day($lastmonth['year'], $lastmonth['month'], false)),
);

$dateStart = genrapportsGetDate('gr_start', false);
$dateEnd = genrapportsGetDate('gr_end', true);
if (empty($dateStart) || empty($dateEnd)) {
	list($dateStart, $dateEnd) = $shortcuts['gr_quick_current'];
}

$error = 0;
if ($dateEnd < $dateStart) {
	$error++;
	setEventMessages($langs->trans('gr_error_enddate_before_startdate'), null, 'errors');
} elseif ($dateEnd >= dol_time_plus_duree($dateStart, 1, 'y')) {
	$error++;
	setEventMessages($langs->trans('gr_error_morethan_oneyear'), null, 'errors');
}

$reportlabels = array();
foreach (GenRapportsTemplates::REPORTS as $code) {
	$reportlabels[$code] = $langs->transnoentitiesnoconv('gr_report_'.$code);
}

/**
 * Amount as shown in the report
 *
 * @param	float	$amount		Amount (credit - debit)
 * @param	array	$row		Row of the report
 * @return	float
 */
function genrapportsDisplayValue($amount, $row)
{
	if (!empty($row['percent'])) {
		return $amount * 100;
	}
	return empty($row['invert']) ? $amount : -$amount;
}

/**
 * Amount formatted for the screen, a dash for zero
 *
 * @param	float	$amount		Amount
 * @param	bool	$percent	Percentage
 * @return	string				HTML
 */
function genrapportsFormat($amount, $percent = false)
{
	if (abs($amount) < 0.005) {
		return '–';
	}
	$text = price($amount, 0, '', 1, -1, 2);
	if (substr($text, 0, 1) == '-') {
		$text = '−'.substr($text, 1);
	}
	return $text.($percent ? "\xc2\xa0%" : '');
}

/**
 * Row of a report by code
 *
 * @param	array	$data	Report
 * @param	string	$code	Code of the group
 * @return	array|null
 */
function genrapportsRow($data, $code)
{
	foreach ($data['rows'] as $row) {
		if ($row['code'] === (string) $code) {
			return $row;
		}
	}
	return null;
}

/*
 * Actions
 */

$engine = new GenRapportsEngine($db);
$filesuffix = dol_print_date($dateStart, '%Y%m%d', 'tzserver').'-'.dol_print_date($dateEnd, '%Y%m%d', 'tzserver');

// Export d'une balance auxiliaire (clients ou fournisseurs)
if ($action == 'displayaux' && !$error) {
	$aux = GETPOST('aux', 'aZ09');
	if (isset(GenRapportsTemplates::$bilanSubledgers[$aux])) {
		$balances = $engine->loadSubledgerBalances($aux, $dateStart, $dateEnd);
		if ($balances !== false) {
			$lines = array(array(
				$langs->transnoentitiesnoconv('SubledgerAccount'),
				$langs->transnoentitiesnoconv('Label'),
				$langs->transnoentitiesnoconv('Debit'),
				$langs->transnoentitiesnoconv('Credit'),
				$langs->transnoentitiesnoconv('gr_col_balance'),
			));
			$totaldebit = 0;
			$totalcredit = 0;
			foreach ($balances as $line) {
				$totaldebit += $line['debit'];
				$totalcredit += $line['credit'];
				$lines[] = array(
					genrapportsCsvText($line['account'] === '' ? $langs->transnoentitiesnoconv('gr_no_subledger') : $line['account']),
					genrapportsCsvText($line['label']),
					genrapportsCsvAmount($line['debit']),
					genrapportsCsvAmount($line['credit']),
					genrapportsCsvAmount($line['credit'] - $line['debit']),
				);
			}
			$lines[] = array($langs->transnoentitiesnoconv('Total'), '', genrapportsCsvAmount($totaldebit), genrapportsCsvAmount($totalcredit), genrapportsCsvAmount($totalcredit - $totaldebit));
			genrapportsSendCsv('genrapports-balance-'.$aux.'-'.$filesuffix.'.csv', $lines);
		}
		setEventMessages($engine->error, null, 'errors');
	}
}

$data = false;
if (!$error) {
	$data = $engine->compute($report, $dateStart, $dateEnd, $detail);
	if ($data === false) {
		$error++;
		setEventMessages($langs->trans('gr_error_compute').' '.$engine->error, null, 'errors');
	}
}

// Export du rapport
if ($action == 'displaycsv' && $data) {
	$header = array($langs->transnoentitiesnoconv('Code'), $langs->transnoentitiesnoconv('gr_col_group'), $langs->transnoentitiesnoconv('Total'));
	foreach ($data['periods'] as $period) {
		$header[] = $langs->transnoentitiesnoconv('MonthShort'.sprintf('%02d', $period['month'])).' '.$period['year'];
	}
	$lines = array($header);
	foreach ($data['rows'] as $row) {
		$line = array($row['code'], genrapportsCsvText(html_entity_decode($row['label'], ENT_QUOTES, 'UTF-8')), genrapportsCsvAmount(genrapportsDisplayValue($row['total'], $row)));
		foreach ($row['months'] as $amount) {
			$line[] = genrapportsCsvAmount(genrapportsDisplayValue($amount, $row));
		}
		$lines[] = $line;
		foreach ($row['accounts'] as $account) {
			$line = array('', genrapportsCsvText('    '.trim($account['number'].' '.$account['label'])), genrapportsCsvAmount(genrapportsDisplayValue($account['total'], $row)));
			foreach ($account['months'] as $amount) {
				$line[] = genrapportsCsvAmount(genrapportsDisplayValue($amount, $row));
			}
			$lines[] = $line;
		}
	}
	genrapportsSendCsv('genrapports-'.$report.'-'.$filesuffix.'.csv', $lines);
}

/*
 * View
 */

$cssfile = '/genrapports/css/genrapports.css';
$cssfile .= '?v='.((int) @filemtime(dol_buildpath($cssfile, 0)));
$jsfile = '/genrapports/js/genrapports.js';
$jsfile .= '?v='.((int) @filemtime(dol_buildpath($jsfile, 0)));

llxHeader('', $langs->trans('gr_reports'), '', '', 0, 0, array($jsfile), array($cssfile), '', 'mod-genrapports page-index');

$params = array(
	'report' => $report,
	'detail' => $detail,
	'gr_start' => dol_print_date($dateStart, '%Y-%m-%d', 'tzserver'),
	'gr_end' => dol_print_date($dateEnd, '%Y-%m-%d', 'tzserver'),
);
$baseurl = $_SERVER['PHP_SELF'].'?'.http_build_query($params);
$currency = $langs->getCurrencySymbol($conf->currency);
$nbmonths = $data ? count($data['periods']) : 0;

// Rapport également installé dans Dolibarr
$nativeurl = '';
if ($data && GenRapportsPack::isSupported() && isset(GenRapportsPack::NATIVE_REPORTS[$report])) {
	$pack = new GenRapportsPack($db);
	$nativeid = $pack->getReportId($report);
	if ($nativeid > 0) {
		$nativeurl = DOL_URL_ROOT.'/compta/resultat/result.php?'.http_build_query(array(
			'id_report' => $nativeid,
			'showaccountdetail' => $detail,
			'date_startday' => dol_print_date($dateStart, '%d', 'tzserver'),
			'date_startmonth' => dol_print_date($dateStart, '%m', 'tzserver'),
			'date_startyear' => dol_print_date($dateStart, '%Y', 'tzserver'),
			'date_endday' => dol_print_date($dateEnd, '%d', 'tzserver'),
			'date_endmonth' => dol_print_date($dateEnd, '%m', 'tzserver'),
			'date_endyear' => dol_print_date($dateEnd, '%Y', 'tzserver'),
		));
	}
}

print '<div class="gr-app">';

// Bandeau de titre
print '<header class="gr-head">';
print '<div class="gr-head-id">';
print '<div class="gr-head-ico"><span class="fas fa-balance-scale" aria-hidden="true"></span></div>';
print '<div><div class="gr-head-crumb">'.$langs->trans('MenuAccountancy').' › GenRapports</div>';
print '<h1 class="gr-head-title">'.dol_escape_htmltag($reportlabels[$report]).'</h1></div>';
print '</div>';
print '<div class="gr-head-chips">';
print '<span class="gr-chip is-accent">'.dol_print_date($dateStart, 'day', 'tzserver').' → '.dol_print_date($dateEnd, 'day', 'tzserver').'</span>';
if ($nbmonths) {
	print '<span class="gr-chip">'.$langs->trans('gr_months_count', $nbmonths).'</span>';
}
print '</div>';
print '<div class="gr-head-acts">';
if ($nativeurl) {
	print '<a class="gr-btn" href="'.dol_escape_htmltag($nativeurl).'"><span class="fas fa-external-link-alt" aria-hidden="true"></span>'.$langs->trans('gr_native_open').'</a>';
}
if ($data) {
	print '<a class="gr-btn is-outline" href="'.dol_escape_htmltag($baseurl.'&action=displaycsv').'"><span class="fas fa-download" aria-hidden="true"></span>'.$langs->trans('gr_button_export').'</a>';
}
if (genrapportsHasRight('configurer')) {
	print '<a class="gr-btn is-icon" href="'.dol_buildpath('/genrapports/admin/setup.php', 1).'" title="'.dol_escape_htmltag($langs->trans('gr_configuration')).'"><span class="fas fa-cog" aria-hidden="true"></span><span class="gr-sr">'.$langs->trans('gr_configuration').'</span></a>';
}
print '</div>';
print '</header>';

print '<div class="gr-body">';

// Colonne des paramètres
print '<aside class="gr-side">';
print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" class="gr-card gr-form" id="gr-form">';
print '<input type="hidden" name="action" value="display">';
print '<div class="gr-card-title">'.$langs->trans('gr_params').'</div>';
print '<div class="gr-card-body">';

print '<fieldset class="gr-fieldset"><legend class="gr-label">'.$langs->trans('gr_field_report').'</legend><div class="gr-pick">';
foreach (GenRapportsTemplates::REPORTS as $code) {
	print '<input type="radio" class="gr-sr gr-autosubmit" name="report" id="gr-report-'.$code.'" value="'.$code.'"'.($code == $report ? ' checked' : '').'>';
	print '<label for="gr-report-'.$code.'"><span class="gr-pick-dot"></span><span><span class="gr-pick-name">'.dol_escape_htmltag($reportlabels[$code]).'</span>';
	print '<span class="gr-pick-sub">'.$langs->trans('gr_report_'.$code.'_desc').'</span></span></label>';
}
print '</div></fieldset>';

print '<fieldset class="gr-fieldset"><legend class="gr-label">'.$langs->trans('gr_field_period').'</legend>';
print '<div class="gr-dates">';
print '<input class="gr-input" type="date" name="gr_start" id="gr-start" value="'.$params['gr_start'].'" required aria-label="'.dol_escape_htmltag($langs->trans('DateStart')).'">';
print '<input class="gr-input" type="date" name="gr_end" id="gr-end" value="'.$params['gr_end'].'" required aria-label="'.dol_escape_htmltag($langs->trans('DateEnd')).'">';
print '</div>';
print '<div class="gr-quick">';
foreach ($shortcuts as $key => $range) {
	print '<button type="button" data-start="'.dol_print_date($range[0], '%Y-%m-%d', 'tzserver').'" data-end="'.dol_print_date($range[1], '%Y-%m-%d', 'tzserver').'">'.$langs->trans($key).'</button>';
}
print '</div>';
print '<div class="gr-hint">'.$langs->trans('gr_period_hint').'</div>';
print '</fieldset>';

print '<fieldset class="gr-fieldset"><legend class="gr-label">'.$langs->trans('gr_field_detail').'</legend><div class="gr-seg">';
foreach (array('no', 'yes', 'all') as $code) {
	print '<input type="radio" class="gr-sr gr-autosubmit" name="detail" id="gr-detail-'.$code.'" value="'.$code.'"'.($code == $detail ? ' checked' : '').'>';
	print '<label for="gr-detail-'.$code.'" title="'.dol_escape_htmltag($langs->trans('gr_detail_'.$code.'_help')).'">'.$langs->trans('gr_detail_'.$code).'</label>';
}
print '</div></fieldset>';

print '<button type="submit" class="gr-go">'.$langs->trans('gr_button_show').'</button>';
print '</div>';
print '</form>';

// Exports
$exports = array(
	array('url' => $baseurl.'&action=displaycsv', 'name' => dol_escape_htmltag($reportlabels[$report]), 'sub' => $langs->trans('gr_export_report')),
);
foreach (GenRapportsTemplates::$bilanSubledgers as $aux => $def) {
	$exports[] = array('url' => $baseurl.'&action=displayaux&aux='.$aux, 'name' => $langs->trans('gr_export_aux_'.$aux), 'sub' => $langs->trans('gr_export_aux', $aux));
}
print '<section class="gr-card">';
print '<div class="gr-card-title is-list">'.$langs->trans('gr_exports').'</div>';
print '<div class="gr-exports">';
foreach ($exports as $export) {
	print '<a class="gr-export" href="'.dol_escape_htmltag($export['url']).'"><span class="gr-export-ico"><span class="fas fa-download" aria-hidden="true"></span></span>';
	print '<span><span class="gr-export-name">'.$export['name'].'</span><span class="gr-export-sub">'.$export['sub'].'</span></span></a>';
}
print '</div>';
print '</section>';
print '</aside>';

// Contenu
print '<div class="gr-main">';

if (!$data) {
	print '<section class="gr-card"><div class="gr-empty">'.$langs->trans('gr_no_report').'</div></section>';
} else {
	$keyrows = GenRapportsTemplates::$keyRows[$report];

	// Tuiles de chiffres
	print '<div class="gr-tiles">';
	foreach (GenRapportsTemplates::$tiles[$report] as $tile) {
		if (!empty($tile['gap'])) {
			$balanced = abs((float) $data['gap']) < 0.005;
			print '<div class="gr-tile"><div class="gr-tile-label">'.$langs->trans('gr_tile_balance').'</div>';
			if ($balanced) {
				print '<span class="gr-state is-ok"><span class="fas fa-check" aria-hidden="true"></span>'.$langs->trans('gr_tile_balanced').'</span>';
			} else {
				print '<span class="gr-state is-warn">'.$langs->trans('gr_tile_gap', genrapportsFormat($data['gap'])."\xc2\xa0".$currency).'</span>';
			}
			print '<div class="gr-tile-sub">'.$langs->trans($balanced ? 'gr_tile_balanced_note' : 'gr_tile_gap_note').'</div>';
			print '</div>';
			continue;
		}
		$row = genrapportsRow($data, $tile['code']);
		if ($row === null) {
			continue;
		}
		$value = genrapportsDisplayValue($row['total'], $row);
		print '<div class="gr-tile'.(!empty($tile['key']) ? ' is-key' : '').'">';
		print '<div class="gr-tile-label">'.$langs->trans($tile['label']).'</div>';
		print '<div class="gr-tile-value'.($value <= -0.005 ? ' is-neg' : '').'">'.genrapportsFormat($value).'<small>'.$currency.'</small></div>';
		if (!empty($tile['sub'])) {
			$subrow = genrapportsRow($data, $tile['sub'][1]);
			if ($subrow !== null) {
				$subvalue = genrapportsDisplayValue($subrow['total'], $subrow);
				$subtext = $subrow['percent'] ? genrapportsFormat($subvalue, true) : genrapportsFormat($subvalue)."\xc2\xa0".$currency;
				print '<div class="gr-tile-sub">'.$langs->trans($tile['sub'][0], '<b>'.$subtext.'</b>').'</div>';
			}
		}
		if (!empty($tile['note'])) {
			print '<div class="gr-tile-sub">'.$langs->trans($tile['note']).'</div>';
		}
		if (!empty($tile['spark']) && count($row['months']) > 1) {
			$months = array();
			foreach ($row['months'] as $amount) {
				$months[] = genrapportsDisplayValue($amount, $row);
			}
			$max = max(0.01, max(array_map('abs', $months)));
			$hasneg = min($months) <= -0.005;
			print '<div class="gr-spark" aria-hidden="true">';
			$last = count($months) - 1;
			foreach (array_values($months) as $i => $amount) {
				$height = (int) round(abs($amount) / $max * ($hasneg ? 50 : 100));
				$period = $data['periods'][$i];
				print '<i'.($i == $last ? ' class="is-last"' : '').' title="'.dol_escape_htmltag($langs->transnoentitiesnoconv('MonthShort'.sprintf('%02d', $period['month'])).' '.$period['year'].' : '.price($amount, 0, '', 1, -1, 2).' '.$currency).'">';
				print '<span class="up" style="height:'.($amount >= 0 ? $height : 0).'%"></span>';
				if ($hasneg) {
					print '<span class="dn" style="height:'.($amount < 0 ? $height : 0).'%"></span>';
				}
				print '</i>';
			}
			print '</div>';
		}
		print '</div>';
	}
	print '</div>';

	// Bandeaux
	if (!empty($data['unclassified'])) {
		$total = 0;
		$items = '';
		foreach ($data['unclassified'] as $line) {
			$total += $line['total'];
			$items .= '<li>'.dol_escape_htmltag(trim($line['number'].' '.$line['label'])).' : '.genrapportsFormat($line['total'])."\xc2\xa0".$currency.'</li>';
		}
		print '<div class="gr-banner is-warn"><span class="fas fa-exclamation-triangle" aria-hidden="true"></span><div class="gr-banner-txt">';
		print $langs->trans('gr_unclassified', count($data['unclassified']), genrapportsFormat($total)."\xc2\xa0".$currency);
		print '<ul class="gr-banner-list">'.$items.'</ul></div></div>';
	}
	if ($data['legacy'] > 0) {
		print '<div class="gr-banner is-info"><span class="fas fa-info-circle" aria-hidden="true"></span><div class="gr-banner-txt">'.$langs->trans('gr_legacy_ignored', $data['legacy']);
		if (genrapportsHasRight('configurer')) {
			print ' <a href="'.dol_buildpath('/genrapports/admin/setup.php', 1).'#gr-cleanup">'.$langs->trans('gr_legacy_cleanup_link').'</a>';
		}
		print '</div></div>';
	}
	foreach ($engine->warnings as $warning) {
		print '<div class="gr-banner is-warn"><span class="fas fa-exclamation-triangle" aria-hidden="true"></span><div class="gr-banner-txt">'.dol_escape_htmltag($warning).'</div></div>';
	}

	// Tableau
	$nbcols = 2 + $nbmonths;
	print '<section class="gr-card gr-report">';
	print '<div class="gr-tools">';
	print '<label class="gr-search"><span class="fas fa-search" aria-hidden="true"></span><input type="search" id="gr-filter" placeholder="'.dol_escape_htmltag($langs->trans('gr_search')).'" aria-label="'.dol_escape_htmltag($langs->trans('gr_search')).'"></label>';
	print '<label class="gr-check"><input type="checkbox" id="gr-hidezero" checked>'.$langs->trans('gr_hide_zero').'</label>';
	if ($detail != 'no') {
		print '<div class="gr-tools-r"><button type="button" class="gr-btn is-small" data-fold="open">'.$langs->trans('gr_expand_all').'</button><button type="button" class="gr-btn is-small" data-fold="close">'.$langs->trans('gr_collapse_all').'</button></div>';
	}
	print '</div>';

	print '<div class="gr-scroll">';
	print '<table class="gr-table" id="gr-table">';
	print '<thead><tr><th class="gr-lab" scope="col">'.$langs->trans('gr_col_group').'</th><th class="gr-tot" scope="col">'.$langs->trans('Total').'</th>';
	foreach ($data['periods'] as $period) {
		print '<th scope="col">'.$langs->trans('MonthShort'.sprintf('%02d', $period['month'])).'<small>'.$period['year'].'</small></th>';
	}
	print '</tr></thead><tbody>';

	$section = '';
	foreach ($data['rows'] as $row) {
		if ($report == 'bilan') {
			$current = ((int) $row['code'] < GenRapportsTemplates::BILAN_ASSETS_BELOW) ? 'assets' : 'liabilities';
			if ($current != $section) {
				$section = $current;
				print '<tr class="gr-section" data-section="'.$section.'"><td colspan="'.$nbcols.'"><span>'.$langs->trans('gr_section_'.$section).'</span></td></tr>';
			}
		}
		$code = dol_escape_htmltag($row['code']);
		$values = array_merge(array($row['total']), $row['months']);
		$iszero = true;
		foreach ($values as $amount) {
			if (abs($amount) >= 0.005) {
				$iszero = false;
				break;
			}
		}
		$hasaccounts = !empty($row['accounts']);
		$keyrow = in_array($row['code'], $keyrows, true);
		$classes = $keyrow ? 'gr-key' : ($row['formula'] ? 'gr-sub' : 'gr-group');
		if ($hasaccounts) {
			$classes .= ' has-acc';
		}
		if ($iszero) {
			$classes .= ' is-zero';
		}
		print '<tr class="'.$classes.'" data-code="'.$code.'" data-search="'.dol_escape_htmltag(dol_strtolower($row['code'].' '.$row['label'])).'">';
		print '<th class="gr-lab" scope="row"><div class="gr-cell">';
		if ($hasaccounts) {
			print '<button type="button" class="gr-fold" aria-expanded="false" aria-label="'.dol_escape_htmltag($langs->trans('gr_show_accounts')).'"><span class="fas fa-caret-right" aria-hidden="true"></span></button>';
		} else {
			print '<span class="gr-fold-ph"></span>';
		}
		print '<span class="gr-code">'.$code.'</span><span class="gr-name">'.dol_escape_htmltag($row['label']).'</span>';
		if ($hasaccounts) {
			print '<span class="gr-count">'.count($row['accounts']).'</span>';
		}
		print '</div></th>';
		foreach ($values as $i => $amount) {
			$amount = genrapportsDisplayValue($amount, $row);
			$cell = ($i == 0 ? 'gr-tot' : '');
			if (abs($amount) < 0.005) {
				$cell .= ' is-zero';
			} elseif ($amount < 0 && ($row['formula'] || $keyrow)) {
				$cell .= ' is-neg';
			}
			print '<td'.(trim($cell) ? ' class="'.trim($cell).'"' : '').'>'.genrapportsFormat($amount, $row['percent']).'</td>';
		}
		print '</tr>';

		$nb = count($row['accounts']);
		foreach ($row['accounts'] as $j => $account) {
			print '<tr class="gr-acc'.($j == $nb - 1 ? ' is-last' : '').'" data-parent="'.$code.'" data-search="'.dol_escape_htmltag(dol_strtolower($account['number'].' '.$account['label'])).'" hidden>';
			print '<th class="gr-lab" scope="row"><div class="gr-cell"><span class="gr-num">'.dol_escape_htmltag($account['number']).'</span><span>'.dol_escape_htmltag($account['label']).'</span>';
			if ($account['computed']) {
				print '<span class="gr-tag" title="'.dol_escape_htmltag($langs->trans('gr_computed_help')).'">'.$langs->trans('gr_computed').'</span>';
			}
			print '</div></th>';
			foreach (array_merge(array($account['total']), $account['months']) as $i => $amount) {
				$amount = genrapportsDisplayValue($amount, $row);
				$cell = trim(($i == 0 ? 'gr-tot' : '').(abs($amount) < 0.005 ? ' is-zero' : ''));
				print '<td'.($cell ? ' class="'.$cell.'"' : '').'>'.genrapportsFormat($amount).'</td>';
			}
			print '</tr>';
		}
	}
	print '<tr class="gr-nomatch" hidden><td colspan="'.$nbcols.'">'.$langs->trans('gr_no_match').'</td></tr>';
	print '</tbody></table>';
	print '</div>';
	print '<div class="gr-foot"><span>'.$langs->trans('gr_readonly_note').'</span><span>'.$langs->trans('gr_generated', dol_print_date($data['generated'], 'dayhour', 'tzuser')).'</span></div>';
	print '</section>';
}

print '</div>'; // gr-main
print '</div>'; // gr-body
print '</div>'; // gr-app

// End of page
llxFooter();
$db->close();
