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
 * \file    genrapports/core/modules/modGenRapports.class.php
 * \brief   Descripteur du module GenRapports
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Module GenRapports : Bilan, Compte de résultat et SIG français
 */
class modGenRapports extends DolibarrModules
{
	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->numero = 300304;
		$this->rights_class = 'genrapports';
		$this->family = 'Progiseize';
		$this->module_position = '04';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'Bilan, compte de résultat et soldes intermédiaires de gestion (modèles français)';
		$this->descriptionlong = 'Calcule le bilan, le compte de résultat et les SIG à partir du grand livre, sans rien y écrire. À partir de Dolibarr 25, installe aussi le compte de résultat et les SIG dans les rapports personnalisés de Dolibarr.';
		$this->editor_name = 'Progiseize';
		$this->editor_url = 'https://progiseize.fr';
		$this->version = '2.1.0';
		$this->url_last_version = 'https://modules-api.progiseize.fr/modules/version/300304';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-balance-scale_fas_#545394';

		$this->module_parts = array();
		$this->dirs = array();
		$this->config_page_url = array('setup.php@genrapports');

		$this->hidden = false;
		$this->depends = array('modAccounting');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->phpmin = array(7, 1);
		$this->need_dolibarr_version = array(18, 0);
		$this->langfiles = array('genrapports@genrapports');

		$this->const = array();
		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		// Permissions (identifiants inchangés depuis la 1.x)
		$this->rights = array();
		$r = 0;

		$r++;
		$this->rights[$r][0] = $this->numero.$r;
		$this->rights[$r][1] = 'Consulter les rapports';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'executer';

		$r++;
		$this->rights[$r][0] = $this->numero.$r;
		$this->rights[$r][1] = 'Configurer le module, installer les modèles et nettoyer la version 1.x';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'configurer';

		// Menus
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=accountancy',
			'type' => 'left',
			'titre' => 'GenRapports',
			'prefix' => img_picto('', 'fa-balance-scale_fas_#545394', 'class="paddingright pictofixedwidth"'),
			'mainmenu' => 'accountancy',
			'leftmenu' => 'genrapports',
			'url' => '/genrapports/index.php',
			'langs' => 'genrapports@genrapports',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("genrapports")',
			'perms' => '$user->hasRight("genrapports", "executer")',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param	string	$options	Options when enabling module ('', 'noboxes')
	 * @return	int					1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $conf;

		// Réglage de la 1.x, devenu inutile
		dolibarr_del_const($this->db, 'GENRAPPORTS_NUMBERS_TO_USE', $conf->entity);

		$sql = array(
			// Droit "Lire" de la 1.x, jamais utilisé
			"DELETE FROM ".MAIN_DB_PREFIX."user_rights WHERE fk_id = ".((int) ($this->numero.'3')),
			"DELETE FROM ".MAIN_DB_PREFIX."usergroup_rights WHERE fk_id = ".((int) ($this->numero.'3')),
			"DELETE FROM ".MAIN_DB_PREFIX."rights_def WHERE id = ".((int) ($this->numero.'3'))." AND module = 'genrapports'",
		);
		return $this->_init($sql, $options);
	}

	/**
	 * Function called when module is disabled.
	 *
	 * @param	string	$options	Options when enabling module ('', 'noboxes')
	 * @return	int					1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
