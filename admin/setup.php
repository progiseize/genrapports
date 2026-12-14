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
 * \file    genrapports/admin/setup.php
 * \brief   Modèles dans les rapports de Dolibarr (25+) et nettoyage de GenRapports 1.x
 */

$res = 0;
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
dol_include_once('/genrapports/lib/genrapports.lib.php');
dol_include_once('/genrapports/class/genrapportspack.class.php');

$langs->loadLangs(array('admin', 'accountancy', 'genrapports@genrapports'));

// Access control
if (!isModEnabled('genrapports') || $user->socid > 0 || !genrapportsHasRight('configurer')) {
	accessforbidden();
}

// Supprimer des écritures demande aussi le droit de supprimer des mouvements comptables
if (method_exists($user, 'hasRight')) {
	$candeleteentries = $user->admin || $user->hasRight('accounting', 'mouvements', 'supprimer');
} else {
	$candeleteentries = $user->admin || !empty($user->rights->accounting->mouvements->supprimer);
}

$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$target = GETPOST('target', 'aZ09');
if (!isset(GenRapportsPack::NATIVE_REPORTS[$target])) {
	$target = '';
}

$pack = new GenRapportsPack($db);
$engine = new GenRapportsEngine($db);
$supported = GenRapportsPack::isSupported();

/*
 * Actions
 */

$doactions = array('confirm_enablemulti', 'confirm_install', 'confirm_uninstall', 'resync', 'confirm_deleteentries', 'confirm_deletegroups', 'confirm_deleteexports');
if (in_array($action, $doactions, true) && ($action == 'resync' || $confirm == 'yes')) {
	genrapportsCheckToken();

	if ($action == 'confirm_enablemulti' && $supported && $user->admin) {
		$result = $pack->enableMultiReport();
		if ($result < 0) {
			setEventMessages($pack->error, null, 'errors');
		} else {
			setEventMessages($langs->trans('gr_native_multi_enabled', $result), null, 'mesgs');
		}
	} elseif ($action == 'confirm_install' && $supported && $target && GenRapportsPack::isMultiReportOn()) {
		if ($pack->install($target) < 0) {
			setEventMessages($pack->error, null, 'errors');
		} else {
			setEventMessages($langs->trans('gr_native_installed', $langs->transnoentitiesnoconv('gr_report_'.$target)), null, 'mesgs');
		}
	} elseif ($action == 'resync' && $supported && $target) {
		$result = $pack->resync($target);
		if ($result < 0) {
			setEventMessages($pack->error, null, 'errors');
		} else {
			setEventMessages($langs->trans('gr_native_resynced', $result), null, 'mesgs');
		}
	} elseif ($action == 'confirm_uninstall' && $supported && $target) {
		if ($pack->uninstall($target) < 0) {
			setEventMessages($pack->error, null, 'errors');
		} else {
			setEventMessages($langs->trans('gr_native_uninstalled', $langs->transnoentitiesnoconv('gr_report_'.$target)), null, 'mesgs');
		}
	} elseif ($action == 'confirm_deleteentries' && $candeleteentries) {
		$result = $pack->deleteLegacyEntries();
		if ($result < 0) {
			setEventMessages($pack->error, null, 'errors');
		} else {
			setEventMessages($langs->trans('gr_legacy_entries_deleted', $result), null, 'mesgs');
		}
	} elseif ($action == 'confirm_deletegroups') {
		$result = $pack->deleteLegacyGroups();
		if ($result < 0) {
			setEventMessages($pack->error, null, 'errors');
		} else {
			setEventMessages($langs->trans('gr_legacy_groups_deleted', $result), null, 'mesgs');
		}
	} elseif ($action == 'confirm_deleteexports' && $user->admin) {
		if (dol_delete_dir_recursive(GenRapportsPack::legacyExportDir())) {
			setEventMessages($langs->trans('gr_legacy_exports_deleted'), null, 'mesgs');
		} else {
			setEventMessages($langs->trans('ErrorFailToDeleteDir', GenRapportsPack::legacyExportDir()), null, 'errors');
		}
	}

	header('Location: '.$_SERVER['PHP_SELF'].($action == 'confirm_deleteentries' || $action == 'confirm_deletegroups' || $action == 'confirm_deleteexports' ? '#gr-cleanup' : ''));
	exit;
}

/*
 * View
 */

$form = new Form($db);
$cssfile = '/genrapports/css/genrapports.css';
$cssfile .= '?v='.((int) @filemtime(dol_buildpath($cssfile, 0)));

llxHeader('', $langs->trans('gr_setup_title'), '', '', 0, 0, array(), array($cssfile));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('gr_setup_title'), $linkback, 'title_setup');

$head = genrapportsPrepareHead();
print dol_get_fiche_head($head, 'setup', '', -1);

// Confirmations
$confirmurl = $_SERVER['PHP_SELF'].'?token='.newToken().($target ? '&target='.urlencode($target) : '');
$reportname = $target ? $langs->transnoentitiesnoconv('gr_report_'.$target) : '';
if ($action == 'enablemulti') {
	print $form->formconfirm($confirmurl, $langs->trans('gr_native_multi_enable'), $langs->trans('gr_native_multi_confirm'), 'confirm_enablemulti', '', 0, 1, 0, 600);
} elseif ($action == 'install' && $target) {
	print $form->formconfirm($confirmurl, $langs->trans('gr_native_install'), $langs->trans($pack->getReportId($target) > 0 ? 'gr_native_reinstall_confirm' : 'gr_native_install_confirm', $reportname), 'confirm_install', '', 0, 1, 0, 600);
} elseif ($action == 'uninstall' && $target) {
	print $form->formconfirm($confirmurl, $langs->trans('gr_native_uninstall'), $langs->trans('gr_native_uninstall_confirm', $reportname), 'confirm_uninstall', '', 0, 1, 0, 600);
} elseif ($action == 'deleteentries') {
	print $form->formconfirm($confirmurl, $langs->trans('gr_legacy_entries_delete'), $langs->trans('gr_legacy_entries_confirm', count($engine->getLegacyArtifacts())), 'confirm_deleteentries', '', 0, 1, 0, 600);
} elseif ($action == 'deletegroups') {
	print $form->formconfirm($confirmurl, $langs->trans('gr_legacy_groups_delete'), $langs->trans('gr_legacy_groups_confirm', count($pack->getLegacyGroups())), 'confirm_deletegroups', '', 0, 1, 0, 600);
} elseif ($action == 'deleteexports') {
	print $form->formconfirm($confirmurl, $langs->trans('gr_legacy_exports_delete'), $langs->trans('gr_legacy_exports_confirm'), 'confirm_deleteexports', '', 0, 1, 0, 600);
}

/*
 * Rapports dans Dolibarr
 */
print load_fiche_titre($langs->trans('gr_native_title'), '', '');
print '<p class="opacitymedium">'.$langs->trans('gr_native_desc').'</p>';

if (!$supported) {
	print '<div class="info">'.$langs->trans('gr_native_needs25', DOL_VERSION).'</div>';
} else {
	$multion = GenRapportsPack::isMultiReportOn();
	if (!$multion) {
		print '<div class="warning">'.$langs->trans('gr_native_multi_off');
		if ($user->admin) {
			print '<br><a class="butAction small gr-inline-button" href="'.$_SERVER['PHP_SELF'].'?action=enablemulti&token='.newToken().'">'.$langs->trans('gr_native_multi_enable').'</a>';
		} else {
			print ' '.$langs->trans('gr_native_multi_admin');
		}
		print '</div>';
	}
	print '<p class="opacitymedium">'.$langs->trans(GenRapportsPack::hasRanges() ? 'gr_native_ranges_on' : 'gr_native_ranges_off').'</p>';

	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><th>'.$langs->trans('gr_field_report').'</th><th>'.$langs->trans('Status').'</th><th class="right">'.$langs->trans('Action').'</th></tr>';
	foreach (array_keys(GenRapportsPack::NATIVE_REPORTS) as $report) {
		$status = $pack->getStatus($report);
		print '<tr class="oddeven">';
		print '<td>'.$langs->trans('gr_report_'.$report).'</td>';
		print '<td>';
		if ($status === null) {
			print '<span class="opacitymedium">'.$langs->trans('gr_native_not_installed').'</span>';
		} else {
			print $langs->trans('gr_native_status', $status['groups'], $status['ranges'], $status['fixed'], $status['links']);
		}
		print '</td>';
		print '<td class="right nowraponall">';
		if ($status !== null) {
			print '<a class="butAction small" href="'.DOL_URL_ROOT.'/compta/resultat/result.php?id_report='.((int) $status['id']).'">'.$langs->trans('gr_native_open').'</a>';
			if ($status['fixed'] > 0) {
				print '<a class="butAction small" href="'.$_SERVER['PHP_SELF'].'?action=resync&target='.urlencode($report).'&token='.newToken().'" title="'.dol_escape_htmltag($langs->trans('gr_native_resync_help')).'">'.$langs->trans('gr_native_resync').'</a>';
			}
		}
		if ($multion) {
			print '<a class="butAction small" href="'.$_SERVER['PHP_SELF'].'?action=install&target='.urlencode($report).'&token='.newToken().'">'.$langs->trans($status === null ? 'gr_native_install' : 'gr_native_reinstall').'</a>';
		} else {
			print '<span class="butActionRefused small classfortooltip" title="'.dol_escape_htmltag($langs->trans('gr_native_multi_required')).'">'.$langs->trans('gr_native_install').'</span>';
		}
		if ($status !== null) {
			print '<a class="butActionDelete small" href="'.$_SERVER['PHP_SELF'].'?action=uninstall&target='.urlencode($report).'&token='.newToken().'">'.$langs->trans('gr_native_uninstall').'</a>';
		}
		print '</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
	print '<p class="opacitymedium">'.$langs->trans('gr_native_bilan_note').'</p>';
}

/*
 * Nettoyage de GenRapports 1.x
 */
print '<div id="gr-cleanup"></div>';
print load_fiche_titre($langs->trans('gr_legacy_title'), '', '');
print '<p class="opacitymedium">'.$langs->trans('gr_legacy_desc').'</p>';

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('gr_legacy_item').'</th><th>'.$langs->trans('Status').'</th><th class="right">'.$langs->trans('Action').'</th></tr>';

// Écritures fictives
$artifacts = $engine->getLegacyArtifacts();
print '<tr class="oddeven"><td class="tdtop">'.$langs->trans('gr_legacy_entries').'</td><td>';
if (empty($artifacts)) {
	print '<span class="opacitymedium">'.$langs->trans('gr_legacy_entries_none').'</span>';
} else {
	print '<details><summary>'.$langs->trans('gr_legacy_entries_found', count($artifacts)).'</summary>';
	print '<table class="noborder gr-legacy-table"><tr class="liste_titre"><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('AccountAccounting').'</th><th>'.$langs->trans('Label').'</th><th class="right">'.$langs->trans('Debit').'</th><th class="right">'.$langs->trans('Credit').'</th></tr>';
	foreach ($artifacts as $line) {
		print '<tr class="oddeven"><td>'.dol_print_date($line['doc_date'], 'day').'</td><td>'.dol_escape_htmltag($line['numero_compte']).'</td><td>'.dol_escape_htmltag($line['label_operation']).'</td>';
		print '<td class="right nowraponall">'.price($line['debit'], 0, '', 1, -1, 2).'</td><td class="right nowraponall">'.price($line['credit'], 0, '', 1, -1, 2).'</td></tr>';
	}
	print '</table></details>';
}
print '</td><td class="right tdtop nowraponall">';
if (!empty($artifacts)) {
	if ($candeleteentries) {
		print '<a class="butActionDelete small" href="'.$_SERVER['PHP_SELF'].'?action=deleteentries&token='.newToken().'">'.$langs->trans('Delete').'</a>';
	} else {
		print '<span class="butActionRefused small classfortooltip" title="'.dol_escape_htmltag($langs->trans('gr_legacy_entries_right')).'">'.$langs->trans('Delete').'</span>';
	}
}
print '</td></tr>';

// Groupes personnalisés laissés par la 1.x
$legacygroups = $pack->getLegacyGroups();
print '<tr class="oddeven"><td class="tdtop">'.$langs->trans('gr_legacy_groups').'</td><td>';
if (empty($legacygroups)) {
	print '<span class="opacitymedium">'.$langs->trans('gr_legacy_groups_none').'</span>';
} else {
	print '<details><summary>'.$langs->trans('gr_legacy_groups_found', count($legacygroups)).'</summary><ul class="gr-legacy-list">';
	foreach ($legacygroups as $group) {
		print '<li>'.dol_escape_htmltag($group['code'].' '.$group['label']).'</li>';
	}
	print '</ul></details>';
}
print '</td><td class="right tdtop nowraponall">';
if (!empty($legacygroups)) {
	print '<a class="butActionDelete small" href="'.$_SERVER['PHP_SELF'].'?action=deletegroups&token='.newToken().'">'.$langs->trans('Delete').'</a>';
}
print '</td></tr>';

// Anciens exports CSV
$nbexports = GenRapportsPack::countLegacyExports();
print '<tr class="oddeven"><td>'.$langs->trans('gr_legacy_exports').'</td><td>';
print $nbexports ? $langs->trans('gr_legacy_exports_found', $nbexports) : '<span class="opacitymedium">'.$langs->trans('gr_legacy_exports_none').'</span>';
print '</td><td class="right nowraponall">';
if ($nbexports) {
	if ($user->admin) {
		print '<a class="butActionDelete small" href="'.$_SERVER['PHP_SELF'].'?action=deleteexports&token='.newToken().'">'.$langs->trans('Delete').'</a>';
	} else {
		print '<span class="butActionRefused small classfortooltip" title="'.dol_escape_htmltag($langs->trans('gr_legacy_exports_right')).'">'.$langs->trans('Delete').'</span>';
	}
}
print '</td></tr>';
print '</table>';
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
