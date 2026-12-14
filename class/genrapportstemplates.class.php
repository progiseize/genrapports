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
 * \file    genrapports/class/genrapportstemplates.class.php
 * \brief   Modèles français : Bilan, Compte de résultat, Soldes intermédiaires de gestion
 */

/**
 * Définition des modèles de rapports.
 *
 * Chaque groupe est soit un groupe de comptes (accounts), soit un groupe calculé (formula).
 * Les comptes sont des motifs : "607%" = tous les comptes commençant par 607, "7079" = ce compte exactement.
 * L'ordre des groupes compte : un compte appartient au DERNIER groupe dont un motif lui correspond
 * (ex. "6%" en premier puis "607%" : le 6071 va dans le groupe de "607%").
 * Les montants sont calculés en crédit - débit ; les formules utilisent les codes des groupes.
 * L'affichage est trié par code (position).
 */
class GenRapportsTemplates
{
	const REPORTS = array('bilan', 'compteresult', 'sig');

	/**
	 * Groupes des rapports, dans l'ordre d'attribution des comptes
	 *
	 * @var array<string,array<string,array{formula:string,accounts:string[]}>>
	 */
	public static $groups = array(
		'bilan' => array(
			'10' => array('formula' => '', 'accounts' => array('109%')),
			'20' => array('formula' => '', 'accounts' => array('201%', '2801%')),
			'21' => array('formula' => '', 'accounts' => array('203%', '2803%')),
			'22' => array('formula' => '', 'accounts' => array('205%', '2805%', '2905%')),
			'23' => array('formula' => '', 'accounts' => array('206%', '207%', '2906%', '2807%', '2907%')),
			'24' => array('formula' => '', 'accounts' => array('208%', '2808%', '2908%')),
			'25' => array('formula' => '', 'accounts' => array('237%')),
			'30' => array('formula' => '-1*(20+21+22+23+24+25)', 'accounts' => array()),
			'40' => array('formula' => '', 'accounts' => array('211%', '212%', '2811%', '2911%', '2812%')),
			'41' => array('formula' => '', 'accounts' => array('213%', '214%', '2813%', '2814%')),
			'42' => array('formula' => '', 'accounts' => array('215%', '2815%')),
			'43' => array('formula' => '', 'accounts' => array('218%', '2818%')),
			'44' => array('formula' => '', 'accounts' => array('231%', '2931%')),
			'45' => array('formula' => '', 'accounts' => array('238%')),
			'50' => array('formula' => '-1*(40+41+42+43+44+45)', 'accounts' => array()),
			'60' => array('formula' => '', 'accounts' => array('261%', '266%', '2961%', '2966%')),
			'61' => array('formula' => '', 'accounts' => array('267%', '268%', '2968%', '2967%')),
			'62' => array('formula' => '', 'accounts' => array('271%', '272%', '2971%', '2972%', '27682%')),
			'63' => array('formula' => '', 'accounts' => array('274%', '2974%', '27684%')),
			'64' => array('formula' => '', 'accounts' => array('275%', '2975%', '2761%', '2976%', '27685%', '27688%')),
			'70' => array('formula' => '-1*(60+61+62+63+64)', 'accounts' => array()),
			'80' => array('formula' => '-1*(10)+30+50+70', 'accounts' => array()),
			'90' => array('formula' => '', 'accounts' => array('31%', '32%', '391%', '392%')),
			'91' => array('formula' => '', 'accounts' => array('33%', '34%', '393%', '394%')),
			'92' => array('formula' => '', 'accounts' => array('35%', '395%')),
			'93' => array('formula' => '', 'accounts' => array('37%', '397%')),
			'94' => array('formula' => '', 'accounts' => array('4091%')),
			'100' => array('formula' => '-1*(90+91+92+93+94)', 'accounts' => array()),
			'110' => array('formula' => '', 'accounts' => array('413%', '416%', '417%', '418%', '491%', '41188%')),
			'131' => array('formula' => '', 'accounts' => array('50%', '59%', '500%')),
			'287' => array('formula' => '', 'accounts' => array('43%', '430%', '431%', '437%', '4382%', '4383%', '4386%')),
			'283' => array('formula' => '', 'accounts' => array('17%', '45%', '165%', '166%', '168%', '426%', '450%', '455%', '1675%')),
			'111' => array('formula' => '', 'accounts' => array('495%', '496%', '425%', '441%', '443%', '444%', '451%', '456%', '458%', '462%', '465%', '467%', '478%', '503%', '4097%', '4098%', '4287%', '4387%', '4456%', '4457%', '4487%', '4560%', '4670%', '4673%', '4687%', '4672%', '4096%', '44585%', '40188%', '44581%', '44582%', '44583%', '44586%')),
			'112' => array('formula' => '', 'accounts' => array('4562%')),
			'120' => array('formula' => '-1*(110+111+112)', 'accounts' => array()),
			'130' => array('formula' => '', 'accounts' => array('5021%')),
			'132' => array('formula' => '', 'accounts' => array('52%')),
			'133' => array('formula' => '', 'accounts' => array('51%', '53%', '54%', '510%', '512%', '517%', '518%')),
			'134' => array('formula' => '', 'accounts' => array('486%')),
			'140' => array('formula' => '-1*(130+131+132+133+134)', 'accounts' => array()),
			'150' => array('formula' => '100+120+140', 'accounts' => array()),
			'160' => array('formula' => '', 'accounts' => array('481%')),
			'170' => array('formula' => '', 'accounts' => array('169%')),
			'180' => array('formula' => '', 'accounts' => array('476%')),
			'190' => array('formula' => '80+150+160+170+180', 'accounts' => array()),
			'200' => array('formula' => '', 'accounts' => array('101%', '108%')),
			'201' => array('formula' => '', 'accounts' => array('104%')),
			'202' => array('formula' => '', 'accounts' => array('105%')),
			'203' => array('formula' => '', 'accounts' => array('107%', '1057%')),
			'210' => array('formula' => '', 'accounts' => array('1061%')),
			'211' => array('formula' => '', 'accounts' => array('1063%')),
			'212' => array('formula' => '', 'accounts' => array('1062%', '1064%')),
			'213' => array('formula' => '', 'accounts' => array('1068%')),
			'214' => array('formula' => '', 'accounts' => array('11%')),
			'215' => array('formula' => '', 'accounts' => array('12%')),
			'216' => array('formula' => '', 'accounts' => array('13%')),
			'217' => array('formula' => '', 'accounts' => array('14%')),
			'220' => array('formula' => '200+201+202+203+210+211+212+213+214+215+216+217', 'accounts' => array()),
			'240' => array('formula' => '', 'accounts' => array('1671%')),
			'241' => array('formula' => '', 'accounts' => array('1674%')),
			'250' => array('formula' => '240+241', 'accounts' => array()),
			'261' => array('formula' => '', 'accounts' => array('15%')),
			'260' => array('formula' => '', 'accounts' => array('151%')),
			'270' => array('formula' => '260+261', 'accounts' => array()),
			'280' => array('formula' => '', 'accounts' => array('161%', '16881%')),
			'281' => array('formula' => '', 'accounts' => array('163%', '16883%')),
			'282' => array('formula' => '', 'accounts' => array('164%', '16884%', '514%', '5186%', '519%')),
			'284' => array('formula' => '', 'accounts' => array('4191%')),
			'285' => array('formula' => '', 'accounts' => array('403%', '4081%', '4088%', '40199%')),
			'286' => array('formula' => '', 'accounts' => array('421%', '422%', '424%', '427%', '4282%', '4283%', '4284%', '4286%')),
			'288' => array('formula' => '', 'accounts' => array('4452%', '4455%', '44580%', '44584%', '44587%')),
			'289' => array('formula' => '', 'accounts' => array('442%', '446%', '447%', '4482%', '4486%')),
			'290' => array('formula' => '', 'accounts' => array('457%', '269%', '279%', '404%', '405%', '464%', '509%', '487%', '477%', '4084%', '41199%', '4196%', '4197%', '4198%', '4686%', '4671%', '467AB%')),
			'300' => array('formula' => '280+281+282+283+284+285+286+287+288+289+290', 'accounts' => array()),
			'320' => array('formula' => '220+250+270+300', 'accounts' => array()),
		),
		'compteresult' => array(
			'34' => array('formula' => '', 'accounts' => array('7%')),
			'10' => array('formula' => '', 'accounts' => array('707%', '709%')),
			'11' => array('formula' => '', 'accounts' => array('701%', '702%', '703%')),
			'12' => array('formula' => '', 'accounts' => array('704%', '705%', '706%', '708%')),
			'20' => array('formula' => '10+11+12', 'accounts' => array()),
			'30' => array('formula' => '', 'accounts' => array('713%')),
			'31' => array('formula' => '', 'accounts' => array('720%', '730%')),
			'32' => array('formula' => '', 'accounts' => array('740%')),
			'33' => array('formula' => '', 'accounts' => array('781%', '791%')),
			'40' => array('formula' => '30+31+32+33+34+20', 'accounts' => array()),
			'60' => array('formula' => '', 'accounts' => array('6%')),
			'50' => array('formula' => '', 'accounts' => array('607%', '6087%', '6097%')),
			'51' => array('formula' => '', 'accounts' => array('6037%')),
			'52' => array('formula' => '', 'accounts' => array('601%', '602%', '6081%', '6082%', '6091%', '6092%')),
			'53' => array('formula' => '', 'accounts' => array('6031%', '6032%')),
			'54' => array('formula' => '', 'accounts' => array('604%', '605%', '606%', '6084%', '6085%', '6086%', '6094%', '6095%', '6096%', '61%', '62%')),
			'55' => array('formula' => '', 'accounts' => array('63%')),
			'56' => array('formula' => '', 'accounts' => array('641%', '644%', '648%')),
			'57' => array('formula' => '', 'accounts' => array('645%', '646%', '647%', '648%')),
			'58' => array('formula' => '', 'accounts' => array('6811%', '6812%')),
			'59' => array('formula' => '', 'accounts' => array('6815%', '6816%', '6817%')),
			'70' => array('formula' => '50+51+52+53+54+55+56+57+58+59+60', 'accounts' => array()),
			'80' => array('formula' => '40+70', 'accounts' => array()),
			'90' => array('formula' => '', 'accounts' => array('755%')),
			'91' => array('formula' => '', 'accounts' => array('655%')),
			'92' => array('formula' => '', 'accounts' => array('761%')),
			'93' => array('formula' => '', 'accounts' => array('762%')),
			'94' => array('formula' => '', 'accounts' => array('763%', '764%', '765%', '768%')),
			'95' => array('formula' => '', 'accounts' => array('786%', '796%')),
			'96' => array('formula' => '', 'accounts' => array('766%')),
			'97' => array('formula' => '', 'accounts' => array('767%')),
			'100' => array('formula' => '92+93+94+95+96+97', 'accounts' => array()),
			'110' => array('formula' => '', 'accounts' => array('686%')),
			'111' => array('formula' => '', 'accounts' => array('661%', '664%', '665%', '668%')),
			'112' => array('formula' => '', 'accounts' => array('666%')),
			'113' => array('formula' => '', 'accounts' => array('667%')),
			'120' => array('formula' => '110+111+112+113', 'accounts' => array()),
			'130' => array('formula' => '100+120', 'accounts' => array()),
			'140' => array('formula' => '40+70+90+91+100+120', 'accounts' => array()),
			'150' => array('formula' => '', 'accounts' => array('771%')),
			'151' => array('formula' => '', 'accounts' => array('775%', '777%', '778%')),
			'152' => array('formula' => '', 'accounts' => array('787%', '798%')),
			'160' => array('formula' => '150+151+152', 'accounts' => array()),
			'170' => array('formula' => '', 'accounts' => array('671%')),
			'171' => array('formula' => '', 'accounts' => array('675%', '678%')),
			'172' => array('formula' => '', 'accounts' => array('687%')),
			'180' => array('formula' => '170+171+172', 'accounts' => array()),
			'190' => array('formula' => '160+180', 'accounts' => array()),
			'200' => array('formula' => '', 'accounts' => array('691%')),
			'210' => array('formula' => '', 'accounts' => array('695%', '697%', '689%', '698%', '699%', '789%')),
			'220' => array('formula' => '40+90+100+160', 'accounts' => array()),
			'230' => array('formula' => '70+91+120+180+200+210', 'accounts' => array()),
			'240' => array('formula' => '220+230', 'accounts' => array()),
		),
		'sig' => array(
			'10' => array('formula' => '', 'accounts' => array('701%')),
			'12' => array('formula' => '', 'accounts' => array('706%', '7083%')),
			'20' => array('formula' => '10+12', 'accounts' => array()),
			'30' => array('formula' => '', 'accounts' => array('707%', '7070%', '7071%', '70791%', '7085%', '7089%', '70891%', '709%', '7097%')),
			'31' => array('formula' => '', 'accounts' => array('7079', '70790%')),
			'40' => array('formula' => '30+31', 'accounts' => array()),
			'60' => array('formula' => '20+40', 'accounts' => array()),
			'167' => array('formula' => '', 'accounts' => array('604%', '6040%')),
			'90' => array('formula' => '', 'accounts' => array('611%', '6041%')),
			'91' => array('formula' => '', 'accounts' => array('6241%', '6242%', '6244%')),
			'100' => array('formula' => '90+91', 'accounts' => array()),
			'110' => array('formula' => '', 'accounts' => array('607%', '609%')),
			'111' => array('formula' => '', 'accounts' => array('6037%')),
			'120' => array('formula' => '110+111', 'accounts' => array()),
			'130' => array('formula' => '20', 'accounts' => array()),
			'140' => array('formula' => '40+120+90+91', 'accounts' => array()),
			'150' => array('formula' => '130+140', 'accounts' => array()),
			'160' => array('formula' => '150/60', 'accounts' => array()),
			'166' => array('formula' => '', 'accounts' => array('606%', '6060%', '6064%', '6181%', '623%', '6230%', '6234%', '6236%', '6238%', '651%')),
			'164' => array('formula' => '', 'accounts' => array('60611%', '60612%')),
			'165' => array('formula' => '', 'accounts' => array('6063%')),
			'175' => array('formula' => '', 'accounts' => array('613%', '626%', '6130%', '6131%', '61352%', '6156%', '6261%', '6262%')),
			'172' => array('formula' => '', 'accounts' => array('615%', '6150%', '6155%', '61550%')),
			'168' => array('formula' => '', 'accounts' => array('6132%', '6152%')),
			'170' => array('formula' => '', 'accounts' => array('61361%', '61362%', '61368%', '61552%')),
			'176' => array('formula' => '', 'accounts' => array('6231%')),
			'177' => array('formula' => '', 'accounts' => array('616%')),
			'178' => array('formula' => '', 'accounts' => array('6226%', '6227%', '6281%')),
			'180' => array('formula' => '', 'accounts' => array('60613%', '6251%', '6257%')),
			'181' => array('formula' => '', 'accounts' => array('627%', '6273%', '6275%', '6272%')),
			'182' => array('formula' => '', 'accounts' => array('6271%')),
			'190' => array('formula' => '164+165+166+167+168+170+172+175+176+177+178+180+181+182', 'accounts' => array()),
			'200' => array('formula' => '150+190', 'accounts' => array()),
			'210' => array('formula' => '', 'accounts' => array('6411%', '6414%', '6451%', '6453%', '6456%')),
			'220' => array('formula' => '210', 'accounts' => array()),
			'231' => array('formula' => '', 'accounts' => array('6211%')),
			'240' => array('formula' => '231', 'accounts' => array()),
			'250' => array('formula' => '', 'accounts' => array('62823%', '633%', '6475%')),
			'260' => array('formula' => '220+240+250', 'accounts' => array()),
			'280' => array('formula' => '260', 'accounts' => array()),
			'290' => array('formula' => '', 'accounts' => array('74%')),
			'292' => array('formula' => '', 'accounts' => array('6312%', '6313%', '63511%', '6354%', '637%')),
			'300' => array('formula' => '200+280+290+292', 'accounts' => array()),
			'310' => array('formula' => '300+(-1)*292', 'accounts' => array()),
			'320' => array('formula' => '', 'accounts' => array('758%', '763%', '79%', '791%')),
			'321' => array('formula' => '', 'accounts' => array('68111%', '68112%')),
			'322' => array('formula' => '', 'accounts' => array('6875%')),
			'323' => array('formula' => '', 'accounts' => array('78725%')),
			'324' => array('formula' => '', 'accounts' => array('654%', '658%')),
			'330' => array('formula' => '300+320+321+322+323+324', 'accounts' => array()),
			'340' => array('formula' => '', 'accounts' => array('661%')),
			'343' => array('formula' => '', 'accounts' => array('768%')),
			'350' => array('formula' => '340+343', 'accounts' => array()),
			'360' => array('formula' => '330+350', 'accounts' => array()),
			'370' => array('formula' => '', 'accounts' => array('671%', '6712%')),
			'380' => array('formula' => '370', 'accounts' => array()),
			'390' => array('formula' => '360+380', 'accounts' => array()),
			'410' => array('formula' => '390', 'accounts' => array()),
			'420' => array('formula' => '390+(-1)*350+(-0.15)*172+(-0.15)*168+(-1)*321', 'accounts' => array()),
			'430' => array('formula' => '410', 'accounts' => array()),
		),
	);

	/**
	 * Bilan : comptes classés à l'actif ou au passif selon le signe de leur solde sur la période.
	 * Un compte suit la règle dont le préfixe est le plus long. Solde = crédit - débit :
	 * négatif (débiteur) -> groupe 'debit', positif ou nul -> groupe 'credit'.
	 *
	 * @var array<string,array{debit:string,credit:string}>
	 */
	public static $bilanSignRules = array(
		'44587' => array('debit' => '111', 'credit' => '288'),
		'44571' => array('debit' => '111', 'credit' => '288'),
		'445711' => array('debit' => '111', 'credit' => '288'),
		'445712' => array('debit' => '111', 'credit' => '288'),
		'467' => array('debit' => '111', 'credit' => '289'),
		'4513' => array('debit' => '111', 'credit' => '283'),
	);

	/**
	 * Bilan : comptes collectifs répartis compte auxiliaire par compte auxiliaire.
	 * Les soldes débiteurs vont dans le groupe 'debit', les soldes créditeurs dans le groupe 'credit'.
	 *
	 * @var array<string,array{debit:string,credit:string,label:string}>
	 */
	public static $bilanSubledgers = array(
		'401' => array('debit' => '111', 'credit' => '285', 'label' => 'gr_subledger_suppliers'),
		'411' => array('debit' => '110', 'credit' => '290', 'label' => 'gr_subledger_customers'),
	);

	/** Bilan : groupe qui reçoit le résultat calculé, et groupe du compte de résultat qui le donne */
	const BILAN_RESULT_GROUP = '215';
	const COMPTERESULT_RESULT_GROUP = '240';

	/** Bilan : groupe de total de l'actif et du passif (contrôle d'équilibre) */
	const BILAN_TOTAL_ASSETS = '190';
	const BILAN_TOTAL_LIABILITIES = '320';

	/** Bilan : les groupes de comptes dont le code est inférieur sont à l'actif, affichés en débit - crédit */
	const BILAN_ASSETS_BELOW = 200;

	/**
	 * Groupes affichés en pourcentage
	 *
	 * @var array<string,string[]>
	 */
	public static $percentGroups = array('sig' => array('160'));

	/**
	 * Classes de comptes qu'un rapport doit couvrir (liste des comptes non classés)
	 *
	 * @var array<string,string[]>
	 */
	public static $coveredClasses = array(
		'bilan' => array('1', '2', '3', '4', '5'),
		'compteresult' => array('6', '7'),
		'sig' => array(),
	);

	/**
	 * Totaux mis en avant dans le tableau
	 *
	 * @var array<string,string[]>
	 */
	public static $keyRows = array(
		'bilan' => array('190', '320'),
		'compteresult' => array('80', '240'),
		'sig' => array('150', '200', '300', '410'),
	);

	/**
	 * Tuiles de chiffres affichées au-dessus du tableau.
	 * code : groupe affiché ; label : clé de langue ; sub : [clé de langue, groupe] pour la ligne « dont » ;
	 * note : clé de langue d'une ligne fixe ; spark : mini-graphique mois par mois ; key : tuile principale ; gap : équilibre du bilan.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	public static $tiles = array(
		'bilan' => array(
			array('code' => '190', 'label' => 'gr_tile_assets', 'sub' => array('gr_tile_cash', '133')),
			array('code' => '320', 'label' => 'gr_tile_liabilities', 'sub' => array('gr_tile_equity', '220')),
			array('code' => '215', 'label' => 'gr_tile_result', 'note' => 'gr_tile_result_note'),
			array('gap' => true),
		),
		'compteresult' => array(
			array('code' => '20', 'label' => 'gr_tile_turnover', 'spark' => true),
			array('code' => '80', 'label' => 'gr_tile_operating', 'spark' => true),
			array('code' => '130', 'label' => 'gr_tile_financial', 'spark' => true),
			array('code' => '240', 'label' => 'gr_tile_profit', 'spark' => true, 'key' => true),
		),
		'sig' => array(
			array('code' => '150', 'label' => 'gr_tile_grossmargin', 'sub' => array('gr_tile_marginrate', '160')),
			array('code' => '200', 'label' => 'gr_tile_addedvalue', 'spark' => true),
			array('code' => '300', 'label' => 'gr_tile_ebe', 'spark' => true),
			array('code' => '410', 'label' => 'gr_tile_net', 'spark' => true, 'key' => true),
		),
	);

	/**
	 * Is this a known report code
	 *
	 * @param	string	$report		Report code
	 * @return	bool
	 */
	public static function isReport($report)
	{
		return in_array($report, self::REPORTS, true);
	}

	/**
	 * Groups of a report, sorted by position (code)
	 *
	 * @param	string	$report		Report code
	 * @return	array<string,array{formula:string,accounts:string[]}>
	 */
	public static function getSortedGroups($report)
	{
		$groups = array();
		foreach (self::$groups[$report] as $code => $group) {
			$groups[(string) $code] = $group;
		}
		uksort($groups, function ($a, $b) {
			return (int) $a - (int) $b;
		});
		return $groups;
	}

	/**
	 * Translation key of the label of a group
	 *
	 * @param	string	$report		Report code
	 * @param	string	$code		Group code
	 * @return	string
	 */
	public static function labelKey($report, $code)
	{
		return 'gr_group'.$report.'_'.$code;
	}

	/**
	 * Matching rules of a report, in the order of attribution
	 *
	 * @param	string	$report		Report code
	 * @return	array<int,array{group:string,prefix:string,exact:bool}>
	 */
	public static function getRules($report)
	{
		$rules = array();
		foreach (self::$groups[$report] as $code => $group) {
			foreach ($group['accounts'] as $pattern) {
				$exact = (substr($pattern, -1) !== '%');
				$rules[] = array('group' => (string) $code, 'prefix' => rtrim($pattern, '%'), 'exact' => $exact);
			}
		}
		return $rules;
	}

	/**
	 * Group of an account number: the last rule that matches wins
	 *
	 * @param	array<int,array{group:string,prefix:string,exact:bool}>	$rules	Rules from getRules()
	 * @param	string	$number		Account number
	 * @return	string				Group code, '' if no rule matches
	 */
	public static function matchGroup($rules, $number)
	{
		$number = (string) $number;
		$found = '';
		foreach ($rules as $rule) {
			if ($rule['exact'] ? ($number === $rule['prefix']) : (strpos($number, $rule['prefix']) === 0)) {
				$found = $rule['group'];
			}
		}
		return $found;
	}

	/**
	 * Bilan: sign rule followed by an account (longest prefix)
	 *
	 * @param	string	$number		Account number
	 * @return	string				Prefix of the rule, '' if none
	 */
	public static function bilanSignRule($number)
	{
		$best = '';
		foreach (array_keys(self::$bilanSignRules) as $prefix) {
			$prefix = (string) $prefix;
			if (strpos((string) $number, $prefix) === 0 && strlen($prefix) > strlen($best)) {
				$best = $prefix;
			}
		}
		return $best;
	}

	/**
	 * Bilan: collective account of an account number
	 *
	 * @param	string	$number		Account number
	 * @return	string				Collective prefix, '' if none
	 */
	public static function bilanSubledger($number)
	{
		foreach (array_keys(self::$bilanSubledgers) as $prefix) {
			if (strpos((string) $number, (string) $prefix) === 0) {
				return (string) $prefix;
			}
		}
		return '';
	}

	/**
	 * Account range (Dolibarr 25 syntax "6,!607") giving exactly the accounts of a group.
	 * The range is checked against the account numbers given and test numbers built from the rules.
	 *
	 * @param	string		$report		Report code
	 * @param	string		$code		Group code
	 * @param	string[]	$numbers	Real account numbers to check
	 * @return	string					Range, '' if the group cannot be described by a range
	 */
	public static function buildRange($report, $code, $numbers = array())
	{
		$rules = self::getRules($report);
		$includes = array();
		$excludes = array();
		$count = count($rules);
		foreach ($rules as $i => $rule) {
			if ($rule['group'] !== $code) {
				continue;
			}
			if ($rule['exact']) {
				return '';
			}
			$overridden = false;
			for ($j = $i + 1; $j < $count; $j++) {
				if ($rules[$j]['group'] !== $code && !$rules[$j]['exact'] && strpos($rule['prefix'], $rules[$j]['prefix']) === 0) {
					$overridden = true;
					break;
				}
			}
			if ($overridden) {
				continue;
			}
			$includes[$rule['prefix']] = 1;
			for ($j = $i + 1; $j < $count; $j++) {
				$other = $rules[$j];
				if ($other['group'] !== $code && $other['prefix'] !== $rule['prefix'] && strpos($other['prefix'], $rule['prefix']) === 0) {
					$excludes[$other['prefix']] = 1;
				}
			}
		}
		if (empty($includes)) {
			return '';
		}
		// Drop exclusions already covered by a shorter one
		$excludes = array_keys($excludes);
		$kept = array();
		foreach ($excludes as $exclude) {
			$covered = false;
			foreach ($excludes as $other) {
				if ($other !== $exclude && strpos($exclude, $other) === 0) {
					$covered = true;
					break;
				}
			}
			if (!$covered) {
				$kept[] = '!'.$exclude;
			}
		}
		$range = implode(',', array_merge($kept, array_keys($includes)));
		if (strlen($range) > 255) {
			return '';
		}

		// Check: the range must give exactly the accounts the rules give
		$tests = array();
		foreach ($rules as $rule) {
			foreach (array('', '0', '1', '5', '9', '00', '99', '000000', '8888') as $suffix) {
				$tests[$rule['prefix'].$suffix] = 1;
			}
			for ($l = 1; $l < strlen($rule['prefix']); $l++) {
				$tests[substr($rule['prefix'], 0, $l).'5'] = 1;
			}
		}
		foreach ($numbers as $number) {
			$tests[(string) $number] = 1;
		}
		foreach (array_keys($tests) as $number) {
			$number = (string) $number;
			if (self::isInRange($range, $number) !== (self::matchGroup($rules, $number) === $code)) {
				return '';
			}
		}
		return $range;
	}

	/**
	 * Same rule as AccountancyCategory::isAccountInRange() (Dolibarr 25)
	 *
	 * @param	string	$range		Range
	 * @param	string	$number		Account number
	 * @return	bool
	 */
	public static function isInRange($range, $number)
	{
		$found = false;
		foreach (explode(',', $range) as $item) {
			$item = trim($item);
			$exclude = (substr($item, 0, 1) === '!');
			$prefix = rtrim($exclude ? substr($item, 1) : $item, 'xX');
			if ($prefix === '' || strpos($number, $prefix) !== 0) {
				continue;
			}
			if ($exclude) {
				return false;
			}
			$found = true;
		}
		return $found;
	}
}
