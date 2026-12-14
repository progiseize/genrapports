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
$report = GETPOST('report', 'aZ09');
if (!GenRapportsTemplates::isReport($report)) {
	$report = 'bilan';
}
$detail = GETPOST('detail', 'aZ09');
if (!in_array($detail, array('no', 'yes', 'all'), true)) {
	$detail = 'no';
}

$dateStart = dol_mktime(0, 0, 0, GETPOST('gr_startmonth', 'int'), GETPOST('gr_startday', 'int'), GETPOST('gr_startyear', 'int'), 'tzserver');
$dateEnd = dol_mktime(23, 59, 59, GETPOST('gr_endmonth', 'int'), GETPOST('gr_endday', 'int'), GETPOST('gr_endyear', 'int'), 'tzserver');
if (empty($dateStart) || empty($dateEnd)) {
	// Exercice en cours
	$fiscalmonth = getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1);
	if ($fiscalmonth < 1 || $fiscalmonth > 12) {
		$fiscalmonth = 1;
	}
	$year = (int) date('Y');
	if ((int) date('n') < $fiscalmonth) {
		$year--;
	}
	$dateStart = dol_get_first_day($year, $fiscalmonth, false);
	$dateEnd = dol_time_plus_duree($dateStart, 1, 'y') - 1;
}

$generate = in_array($action, array('display', 'displaycsv', 'displayaux'), true);
$error = 0;
if ($generate) {
	if ($dateEnd < $dateStart) {
		$error++;
		setEventMessages($langs->trans('gr_error_enddate_before_startdate'), null, 'errors');
	} elseif ($dateEnd >= dol_time_plus_duree($dateStart, 1, 'y')) {
		$error++;
		setEventMessages($langs->trans('gr_error_morethan_oneyear'), null, 'errors');
	}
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

/*
 * Actions
 */

$engine = new GenRapportsEngine($db);
$data = false;
if ($generate && !$error) {
	$data = $engine->compute($report, $dateStart, $dateEnd, $detail);
	if ($data === false) {
		$error++;
		setEventMessages($langs->trans('gr_error_compute').' '.$engine->error, null, 'errors');
	}
}

$filesuffix = dol_print_date($dateStart, '%Y%m%d', 'tzserver').'-'.dol_print_date($dateEnd, '%Y%m%d', 'tzserver');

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

// Export d'une balance auxiliaire (bilan)
if ($action == 'displayaux' && $data && $report == 'bilan') {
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

/*
 * View
 */

$form = new Form($db);
$cssfile = '/genrapports/css/genrapports.css';
$cssfile .= '?v='.((int) @filemtime(dol_buildpath($cssfile, 0)));

llxHeader('', $langs->trans('gr_reports'), '', '', 0, 0, array(), array($cssfile));

print load_fiche_titre($langs->trans('gr_index_title'), '', 'accounting');

$head = genrapportsPrepareHead();
print dol_get_fiche_head($head, 'index', '', -1);

print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" class="gr-form">';
print '<input type="hidden" name="action" value="display">';
print '<div class="gr-filters">';
print '<div class="gr-filter"><label for="report">'.$langs->trans('gr_field_report').'</label>';
print $form->selectarray('report', $reportlabels, $report, 0, 0, 0, '', 0, 0, 0, '', 'minwidth200');
print '</div>';
print '<div class="gr-filter"><label>'.$langs->trans('DateStart').'</label>';
print $form->selectDate($dateStart, 'gr_start', 0, 0, 0, '', 1, 0, 0, '', '', '', '', 1, '', '', 'tzserver');
print '</div>';
print '<div class="gr-filter"><label>'.$langs->trans('DateEnd').'</label>';
print $form->selectDate($dateEnd, 'gr_end', 0, 0, 0, '', 1, 0, 0, '', '', '', '', 1, '', '', 'tzserver');
print '</div>';
print '<div class="gr-filter"><label for="detail">'.$langs->trans('gr_field_detail').'</label>';
print $form->selectarray('detail', array('no' => $langs->trans('No'), 'yes' => $langs->trans('AccountWithNonZeroValues'), 'all' => $langs->trans('All')), $detail, 0, 0, 0, '', 0, 0, 0, '', 'minwidth150');
print '</div>';
print '<div class="gr-filter gr-filter-submit"><input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('gr_button_show')).'"></div>';
print '</div>';
print '</form>';

print dol_get_fiche_end();

if ($data) {
	$params = array(
		'report' => $report,
		'detail' => $detail,
		'gr_startday' => dol_print_date($dateStart, '%d', 'tzserver'),
		'gr_startmonth' => dol_print_date($dateStart, '%m', 'tzserver'),
		'gr_startyear' => dol_print_date($dateStart, '%Y', 'tzserver'),
		'gr_endday' => dol_print_date($dateEnd, '%d', 'tzserver'),
		'gr_endmonth' => dol_print_date($dateEnd, '%m', 'tzserver'),
		'gr_endyear' => dol_print_date($dateEnd, '%Y', 'tzserver'),
	);
	$baseurl = $_SERVER['PHP_SELF'].'?'.http_build_query($params);

	$buttons = '<a class="butAction small" href="'.dol_escape_htmltag($baseurl.'&action=displaycsv').'">'.img_picto('', 'download', 'class="paddingright"').$langs->trans('gr_button_export').'</a>';
	if ($report == 'bilan') {
		foreach (array_keys(GenRapportsTemplates::$bilanSubledgers) as $aux) {
			$buttons .= '<a class="butAction small" href="'.dol_escape_htmltag($baseurl.'&action=displayaux&aux='.$aux).'">'.img_picto('', 'download', 'class="paddingright"').$langs->trans('gr_button_export_aux', $aux).'</a>';
		}
	}

	$title = dol_escape_htmltag($reportlabels[$report]).' <span class="opacitymedium gr-period">'.$langs->trans('gr_period', dol_print_date($dateStart, 'day', 'tzserver'), dol_print_date($dateEnd, 'day', 'tzserver')).'</span>';
	print '<div class="gr-result">';
	print load_fiche_titre($title, $buttons, '');

	// Rapport également installé dans Dolibarr
	if (GenRapportsPack::isSupported() && isset(GenRapportsPack::NATIVE_REPORTS[$report])) {
		$pack = new GenRapportsPack($db);
		$nativeid = $pack->getReportId($report);
		if ($nativeid > 0) {
			$nativeurl = DOL_URL_ROOT.'/compta/resultat/result.php?'.http_build_query(array(
				'id_report' => $nativeid,
				'showaccountdetail' => $detail,
				'date_startday' => $params['gr_startday'],
				'date_startmonth' => $params['gr_startmonth'],
				'date_startyear' => $params['gr_startyear'],
				'date_endday' => $params['gr_endday'],
				'date_endmonth' => $params['gr_endmonth'],
				'date_endyear' => $params['gr_endyear'],
			));
			print '<div class="info">'.$langs->trans('gr_native_available').' <a href="'.dol_escape_htmltag($nativeurl).'">'.$langs->trans('gr_native_open').'</a></div>';
		}
	}

	if ($data['legacy'] > 0) {
		$msg = $langs->trans('gr_legacy_ignored', $data['legacy']);
		if (genrapportsHasRight('configurer')) {
			$msg .= ' <a href="'.dol_buildpath('/genrapports/admin/setup.php', 1).'#gr-cleanup">'.$langs->trans('gr_legacy_cleanup_link').'</a>';
		}
		print '<div class="warning">'.$msg.'</div>';
	}
	if ($data['gap'] !== null && abs($data['gap']) >= 0.01) {
		print '<div class="warning">'.$langs->trans('gr_bilan_unbalanced', price($data['gap'], 0, '', 1, -1, 2)).'</div>';
	}
	if (!empty($data['unclassified'])) {
		$total = 0;
		foreach ($data['unclassified'] as $line) {
			$total += $line['total'];
		}
		print '<details class="warning gr-unclassified"><summary>'.$langs->trans('gr_unclassified', count($data['unclassified']), price($total, 0, '', 1, -1, 2)).'</summary>';
		print '<table class="noborder"><tr class="liste_titre"><th>'.$langs->trans('AccountAccounting').'</th><th class="right">'.$langs->trans('gr_col_balance').'</th></tr>';
		foreach ($data['unclassified'] as $line) {
			print '<tr class="oddeven"><td>'.dol_escape_htmltag(trim($line['number'].' - '.$line['label'], ' -')).'</td><td class="right nowraponall">'.price($line['total'], 0, '', 1, -1, 2).'</td></tr>';
		}
		print '</table></details>';
	}
	foreach ($engine->warnings as $warning) {
		print '<div class="warning">'.dol_escape_htmltag($warning).'</div>';
	}

	if ($detail != 'no') {
		print '<div class="gr-toolbar"><a href="#" class="gr-expand-all">'.$langs->trans('gr_expand_all').'</a> &middot; <a href="#" class="gr-collapse-all">'.$langs->trans('gr_collapse_all').'</a></div>';
	}

	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent gr-table">';
	print '<tr class="liste_titre">';
	print '<th class="gr-col-label">'.$langs->trans('gr_col_group').'</th>';
	print '<th class="right nowraponall">'.$langs->trans('Total').'</th>';
	foreach ($data['periods'] as $period) {
		print '<th class="right nowraponall">'.$langs->trans('MonthShort'.sprintf('%02d', $period['month'])).' '.$period['year'].'</th>';
	}
	print '</tr>';

	foreach ($data['rows'] as $row) {
		$hasaccounts = !empty($row['accounts']);
		$target = 'gr-acc-'.preg_replace('/[^0-9A-Za-z]/', '', $row['code']);
		$classes = $row['formula'] ? 'gr-row gr-subtotal' : 'oddeven gr-row gr-group';
		if ($hasaccounts) {
			$classes .= ' gr-toggle';
		}
		print '<tr class="'.$classes.'"'.($hasaccounts ? ' data-target="'.$target.'"' : '').'>';
		print '<td class="gr-col-label">';
		if ($hasaccounts) {
			print '<span class="fas fa-caret-right gr-caret"></span>';
		}
		print '<span class="gr-code">'.dol_escape_htmltag($row['code']).'</span>'.dol_escape_htmltag($row['label']).'</td>';
		$values = array_merge(array($row['total']), $row['months']);
		foreach ($values as $amount) {
			$amount = genrapportsDisplayValue($amount, $row);
			print '<td class="right nowraponall'.(round($amount, 2) == 0 ? ' opacitymedium' : '').'">';
			print $row['percent'] ? price($amount, 0, '', 1, -1, 2).' %' : price($amount, 0, '', 1, -1, 2);
			print '</td>';
		}
		print '</tr>';
		foreach ($row['accounts'] as $account) {
			print '<tr class="oddeven gr-account '.$target.' hideobject">';
			print '<td class="gr-col-label gr-account-label'.($account['computed'] ? ' gr-computed' : '').'">';
			print dol_escape_htmltag(trim($account['number'].' - '.$account['label'], ' -'));
			print '</td>';
			$values = array_merge(array($account['total']), $account['months']);
			foreach ($values as $amount) {
				$amount = genrapportsDisplayValue($amount, $row);
				print '<td class="right nowraponall'.(round($amount, 2) == 0 ? ' opacitymedium' : '').'">'.price($amount, 0, '', 1, -1, 2).'</td>';
			}
			print '</tr>';
		}
	}
	print '</table>';
	print '</div>';
	print '<div class="opacitymedium gr-generated">'.$langs->trans('gr_generated', dol_print_date($data['generated'], 'dayhour', 'tzuser')).'</div>';
	print '</div>';
	?>
<script>
$(function () {
	$('.gr-table').on('click', '.gr-toggle', function () {
		var $row = $(this);
		$row.toggleClass('gr-open');
		$('.' + $row.data('target')).toggleClass('hideobject', !$row.hasClass('gr-open'));
	});
	$('.gr-expand-all, .gr-collapse-all').on('click', function (e) {
		e.preventDefault();
		var open = $(this).hasClass('gr-expand-all');
		$('.gr-toggle').toggleClass('gr-open', open);
		$('.gr-account').toggleClass('hideobject', !open);
	});
});
</script>
	<?php
}

// End of page
llxFooter();
$db->close();
