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
 * \file    genrapports/lib/genrapports.lib.php
 * \brief   Fonctions communes du module
 */

/**
 * Has the current user a permission of the module
 *
 * @param	string	$perm	executer or configurer
 * @return	bool
 */
function genrapportsHasRight($perm)
{
	global $user;

	if (method_exists($user, 'hasRight')) {
		return (bool) $user->hasRight('genrapports', $perm);
	}
	return !empty($user->rights->genrapports->$perm);
}

/**
 * Tabs of the module pages
 *
 * @return	array<int,array<int,string>>
 */
function genrapportsPrepareHead()
{
	global $langs, $conf;

	$langs->load('genrapports@genrapports');

	$h = 0;
	$head = array();

	if (genrapportsHasRight('executer')) {
		$head[$h][0] = dol_buildpath('/genrapports/index.php', 1);
		$head[$h][1] = $langs->trans('gr_reports');
		$head[$h][2] = 'index';
		$h++;
	}
	if (genrapportsHasRight('configurer')) {
		$head[$h][0] = dol_buildpath('/genrapports/admin/setup.php', 1);
		$head[$h][1] = $langs->trans('gr_configuration');
		$head[$h][2] = 'setup';
		$h++;
	}

	complete_head_from_modules($conf, $langs, null, $head, $h, 'genrapports');

	return $head;
}

/**
 * Stop the page if the CSRF token of the request is not the one of the session
 *
 * @return	void
 */
function genrapportsCheckToken()
{
	if (GETPOST('token', 'alpha') !== currentToken()) {
		accessforbidden('Bad value for CSRF token');
	}
}

/**
 * Format an amount for a CSV file (no thousands separator, decimal separator of the language)
 *
 * @param	float	$amount		Amount
 * @return	string
 */
function genrapportsCsvAmount($amount)
{
	global $langs;

	$decimal = $langs->transnoentitiesnoconv('SeparatorDecimal');
	if ($decimal === 'SeparatorDecimal' || $decimal === '') {
		$decimal = ',';
	}
	return number_format((float) $amount, 2, $decimal, '');
}

/**
 * Text for a CSV file: a value a spreadsheet would read as a formula is prefixed with a quote
 *
 * @param	string	$text	Text
 * @return	string
 */
function genrapportsCsvText($text)
{
	$text = (string) $text;
	if ($text !== '' && strpos('=+-@', $text[0]) !== false) {
		$text = "'".$text;
	}
	return $text;
}

/**
 * Send a CSV file (UTF-8, separator ";") and stop
 *
 * @param	string						$filename	File name
 * @param	array<int,array<int,string>>	$lines		Lines
 * @return	void
 */
function genrapportsSendCsv($filename, $lines)
{
	$filename = dol_sanitizeFileName($filename);
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="'.$filename.'"');
	header('Cache-Control: private, max-age=0');
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF");
	foreach ($lines as $line) {
		fputcsv($out, $line, ';', '"', '\\');
	}
	fclose($out);
	exit;
}
