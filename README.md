# GenRapports

Bilan, compte de résultat et soldes intermédiaires de gestion (SIG) selon le plan comptable français, calculés à partir du grand livre de Dolibarr.

- Dolibarr 18 minimum, module Comptabilité (partie double) activé.
- Lecture seule : le module n'écrit rien dans le grand livre ni dans la configuration comptable.
- Période d'un an au plus, colonnes par mois, détail par compte, export CSV.
- Bilan : comptes classés selon le signe de leur solde, clients et fournisseurs répartis par compte auxiliaire, résultat de la période intégré, contrôle d'équilibre.
- Dolibarr 25 et plus : le compte de résultat et les SIG peuvent être installés dans les rapports personnalisés de Dolibarr (Configuration du module).
- Mise à jour depuis la 1.x : la page de configuration liste et supprime ce que l'ancienne version avait écrit (écritures fictives, groupes personnalisés, exports).
