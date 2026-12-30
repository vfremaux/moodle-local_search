<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Language strings of the local_search plugin.
 *
 * @package local_search
 * @copyright 2026 Valery Fremaux
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

// Privacy.
$string['advancedsearch'] = 'Recherche avancée';
$string['all'] = 'Tout';
$string['asynchronous'] = 'Asynchrone (Ajax)';
$string['author'] = 'Auteur';
$string['authorname'] = 'Nom d\'auteur';
$string['back'] = 'Retour';
$string['beadmin'] = 'Vous devez être administrateur pour utiliser cette page.';
$string['blockname'] = 'Recherche globale';
$string['blockssearchmnetfeatures'] = 'Recherche réseau';
$string['blockssearchswitches'] = 'Activation de l\'indexation des blocs';
$string['bytes'] = ' octets (0 pour pas de limite)';
$string['checkdb'] = 'Vérifier la base de données';
$string['checkdbadvice'] = 'Contrôle si votre base de données comporte des problèmes.';
$string['checkdir'] = 'Vérifier le dossier';
$string['checkdiradvice'] = 'Vérifie que le dossier de données existe et qu\'il peut être modifié.';
$string['clearmarks'] = 'Supprimer les marques de recherche';
$string['commenton'] = 'Commenté le ';
$string['configbuttonlabel'] = 'Libellé du bouton';
$string['configbuttonlabel_desc'] = 'Libellé du bouton de lancement de la recherche.';
$string['configdocxtotextcmd'] = 'Chemin vers le convertisseur DOCX to text';
$string['configenablefileindexing'] = 'Indexation des fichiers physiques';
$string['configenablefileindexing_desc'] = 'Si actif, les fichiers physiques attachés aux contenus Moodle ou
aux ressources sont indexées en plein texte.';
$string['configenableglobalsearch'] = 'Activation globale';
$string['configenableglobalsearch_desc'] = 'Si désactivé, aucune indexation ne sera faite et toutes les interfaces relatives
à la recherche globale sont masquées.';
$string['configfiletypes'] = 'Types de fichiers';
$string['configfiletypes_desc'] = 'Listes des types de fichiers (extensions) prises en charge par les conversions plein texte.';
$string['configlimitindexbody'] = 'Limite de corps d\'analyse';
$string['configlimitindexbody_desc'] = 'Limite la taille du corps de texte analysé pour l\'indexation. Ceci peut améliorer
les performances de l\'indexeur, mais faire perdre des capacités de recherche.';
$string['configpdftotextcmd'] = 'Chemin vers pdftotext';
$string['configpdftotextcmd_desc'] = 'Chemin système vers la librairie pdftotext (xpdf)';
$string['configpdftotextparams'] = 'Attributs de ligne de commande de pdftotext';
$string['configpdftotextparams_desc'] = 'Attributs de ligne de commande pour la conversion pdftotext (xpdf)';
$string['configsearchtext'] = 'Texte de recherche';
$string['configsearchtext_desc'] = 'Texte de recherche';
$string['configtypetotxtcmd'] = 'Ligne de commande';
$string['configtypetotxtcmd_desc'] = 'Ligne de commande système du convertiseseur';
$string['configtypetotxtenv'] = 'Ligne d\'environnement système du convertisseur';
$string['configtypetotxtenv_desc'] = 'Une définition d\'environnement si nécessaire.';
$string['configusingsoftlock'] = 'Interblocage logiciel';
$string['configusingsoftlock_desc'] = 'Bascule l\'interblocage des fichiers d\'index en mode "logiciel". Doit être utilisé dans
 cas où l\'indexation continue des ressources est réalisée par plusieurs clusters différents sur un montage NFS partagé.
 L\'interblocage logiciel est moins rigoureux que l\'interblocage physique, mais est le seul moyen de fonctionner sur un
 système clusterisé.';
$string['configutf8transcoding'] = 'Transcodage UTF8 des résultats';
$string['configutf8transcoding_desc'] = 'Ceci ne devrait plus être utile';
$string['configwordtotextcmd'] = 'chemin vers doctotext';
$string['configwordtotextcmd_desc'] = 'Chemin système vers le convertisseur doctotext pour Word';
$string['configwordtotextenv'] = 'Environnement doctotext';
$string['configwordtotextenv_desc'] = 'Variable d\'environnment pour la conversion MSWord';
$string['coresearchswitches'] = 'Recherche sur les éléments centraux';
$string['createanindex'] = 'créer un index';
$string['createdon'] = 'Créé le';
$string['database'] = 'Base de données';
$string['databasestate'] = 'État d\'indexation de la base de données';
$string['datadirectory'] = 'Dossier de données';
$string['deletionsinindex'] = 'Suppressions dans l\'index';
$string['disabled'] = 'Désactivé';
$string['disabledsearch'] = 'Le moteur de recherche est désactivé.';
$string['doctype'] = 'Doctype';
$string['documents'] = 'documents';
$string['documentsfor'] = 'Documents de ';
$string['documentsindatabase'] = 'Documents dans la base de données';
$string['documentsinindex'] = 'Documents dans l\'index';
$string['duration'] = 'Durée';
$string['emptydatabaseerror'] = 'La table n\'est pas dans la base de données ou ne contient aucun enregistrement d\'index.';
$string['enabled'] = 'Activé';
$string['enteryoursearchquery'] = 'Taper votre requête';
$string['errors'] = 'Erreurs ';
$string['filesinindexdirectory'] = 'Fichier dans le répertoire d\'index';
$string['fromutf'] = 'Depuis utf8';
$string['fullwildcardquery'] = 'Une requête composée uniquement de jokers n\'est pas autorisée.';
$string['globalsearchdisabled'] = 'La recherche globale n\'est pas activée.';
$string['go'] = 'Chercher !';
$string['handlingfor'] = 'Traitement supplémentaire pour ';
$string['invalidindexerror'] = 'Le répertoire d\'index contient un index non valide ou rien du tout.';
$string['invalidquery'] = 'La requête de recherche n\'est pas valide (vérifiez les parenthèses, guillemets et jokers).';
$string['ittook'] = 'Il a fallu ';
$string['modulessearchswitches'] = 'Activation de l\'indexation des modules ';
$string['next'] = 'Suite';
$string['nochange'] = 'Pas de conversion';
$string['noindexmessage'] = 'Administrateur&nbsp;: il semble qu\'il n\'y a pas d\'index de recherche. Merci de ';
$string['normalsearch'] = 'Recherche normale';
$string['nosearchableblocks'] = 'aucun bloc cherchable';
$string['nosearchablemodules'] = 'Aucun module d\'activité';
$string['openedon'] = 'ouvert le';
$string['otherssearchswitches'] = 'Autres types de plugins';
$string['pdfhandling'] = 'Prise en charge des PDF';
$string['pluginname'] = 'Moteur de recherche global';
$string['privacy:metadata'] = 'Le moteur de recherche local, bien que pouvant indexer des données liées à des utisateurs, '.
    'ne stocke lui même aucune donnée personnelle.';

$string['resultsreturnedfor'] = ' résultats trouvés pour ';
$string['runindexer'] = 'Lancer l\'indexation (réelle)';
$string['runindexertest'] = 'Lancer un test d\'indexation';
$string['score'] = 'Score';
$string['search'] = 'Chercher';
$string['search:query'] = 'Peut interroger le moteur de recherche';

$string['searchcourses'] = 'Rechercher des cours';
$string['searchdiscovery'] = 'Découverte des objets indexables';
$string['searching'] = 'Recherche dans... ';
$string['searchmoodle'] = 'Rechercher dans Moodle';
$string['seconds'] = ' secondes ';
$string['solutions'] = 'Solutions';
$string['statistics'] = 'Statistiques';
$string['synchronous'] = 'Synchrone';
$string['taskupdateindex'] = 'Mise à jour de l\'index de recherche Lucene';
$string['thesewordshelpimproverank'] = 'Ces termes amélioreront le rang';
$string['thesewordsmustappear'] = 'Ces termes doivent être présents';
$string['thesewordsmustnotappear'] = 'Ces termes ne doivent pas être présents';
$string['tofetchtheseresults'] = 'pour retrouver ces résultats';
$string['totalsize'] = 'Taille totale ';
$string['toutf'] = 'Vers utf8';
$string['type'] = 'Type';
$string['uncompleteindexingerror'] = 'L\'indexation n\'a pas pu être terminée correctement. Veuillez la recommencer.';
$string['usemoodleroot'] = 'Définir les chemins à partir de la racine Moodle';
$string['versiontoolow'] = 'La recherche globale requiert PHP 5.0.0 ou une version ultérieure';
$string['whichmodulestosearch'] = 'Rechercher dans quels modules ?';
$string['wordhandling'] = 'Prise en charge des documents Word Microsoft';
$string['wordsintitle'] = 'Termes dans le titre';
