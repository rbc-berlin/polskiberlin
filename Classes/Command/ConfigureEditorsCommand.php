<?php
/**
 * polski.berlin - TYPO3 Extension
 *
 * Author: Dipl.-Inform. Michał Murawicki
 * Rights holder: Roter Ballonchen-Club e.V.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Oprogramowanie powstało w ramach projektu
 * "polski.berlin - Informacyjny portal polonijny
 * dla Polaków w Berlinie (2026)".
 *
 * Utwór powstał w ramach zlecania przez Kancelarię
 * Senatu realizacji zadań w zakresie opieki nad
 * Polonią i Polakami za granicą w 2026 roku.
 *
 * Projekt współfinansowany ze środków Kancelarii
 * Senatu RP za pośrednictwem Fundacji Wolność
 * i Demokracja, w ramach konkursu
 * "Senat - Polonia 2026".
 */

declare(strict_types=1);

namespace Rbc\Polskiberlin\Command;

use Rbc\Polskiberlin\Account\{AccountScope, DefaultFrontendGroup};
use Rbc\Polskiberlin\Backend\{CatalogTca, EditorialPages, PortalScope};
use Rbc\Polskiberlin\Submission\Moderation;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use TYPO3\CMS\Core\Core\{Bootstrap, Environment};
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\{SiteFinder, SiteSettingsFactory, SiteSettingsService};
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class ConfigureEditorsCommand extends Command
{
    private const FE_GROUP = 'polski.berlin użytkownicy';
    private const BE_GROUP = 'polski.berlin redakcja';
    private const EDITOR = 'redakcja.polskiberlin';
    private const MODULES = ['dashboard', 'web_layout', 'records', 'page_preview', 'media_management', 'polskiberlin_submissions', 'user_setup'];
    private const MEDIA = ['polskiberlin-approved', 'polskiberlin-demo', 'polskiberlin-seo'];
    private const CATALOG = [
        CatalogTca::EVENT, CatalogTca::EVENT_OCCURRENCE, CatalogTca::ORGANIZATION, CatalogTca::ORGANIZATION_PLACE,
        CatalogTca::ORGANIZATION_SOCIAL_LINK, CatalogTca::PLACE, CatalogTca::PLACE_SOCIAL_LINK,
    ];
    private const CONTENT_TYPES = [
        'header', 'text', 'textpic', 'image', 'textmedia', 'bullets', 'table', 'uploads', 'div',
        'menu_abstract', 'menu_categorized_content', 'menu_categorized_pages', 'menu_pages', 'menu_recently_updated',
        'menu_related_pages', 'menu_section', 'menu_section_pages', 'menu_sitemap', 'menu_sitemap_pages', 'shortcut',
        'accordion', 'card_group', 'carousel', 'carousel_fullscreen', 'carousel_small', 'icon_group', 'tab', 'timeline',
        'texticon', 'textteaser', 'quote', 'external_media', 'panel', 'media',
    ];

    public function __construct(
        private readonly ConnectionPool $pool,
        private readonly SiteFinder $sites,
        private readonly SiteSettingsService $settingsService,
        private readonly SiteSettingsFactory $settings,
        private readonly PortalScope $scope,
        private readonly EditorialPages $pages,
        private readonly AccountScope $accounts,
        private readonly DefaultFrontendGroup $frontGroup,
        private readonly StorageRepository $storages,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Zapisz konfigurację i uzupełnij grupy aktywnych kont FE.');
        $this->addOption('create-editor', null, InputOption::VALUE_NONE, 'Utwórz konto redakcyjne z hasłem odczytanym w terminalu.');
        $this->addOption('prepare-editor', null, InputOption::VALUE_NONE, 'Zapisz nieaktywne konto do ręcznego ustawienia hasła w TYPO3.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!Environment::isCli()) {
            return self::FAILURE;
        }
        try {
            return $this->configurePermissions($input, $output);
        } catch (\DomainException $error) {
            $output->writeln('<error>' . $error->getMessage() . '</error>');
            return self::FAILURE;
        }
    }

    private function configurePermissions(InputInterface $input, OutputInterface $output): int
    {
        $site = $this->sites->getSiteByIdentifier(PortalScope::SITE);
        $root = $site->getRootPageId();
        $usersPid = $this->accounts->pid();
        $media = $this->storages->getDefaultStorage();
        if (!$media || !$media->isPublic() || !$media->isWritable() || !$media->isOnline()) {
            throw new \DomainException('Brak dostępnego publicznego magazynu FAL.');
        }
        foreach (self::MEDIA as $folder) {
            if (!$media->hasFolder('/' . $folder . '/')) {
                throw new \DomainException('Brak folderu FAL portalu /' . $folder . '/.');
            }
        }
        $taxonomy = $this->scope->taxonomyPid();
        if (!$this->scope->containsPage($taxonomy)) {
            throw new \DomainException('Nieprawidłowy magazyn taksonomii.');
        }
        $category = $this->uniqueRecord('sys_category', ['pid' => $taxonomy, PortalScope::CATEGORY_FIELD => 'polskiberlin', 'hidden' => 0]);
        if (!$category) {
            throw new \DomainException('Brak korzenia taksonomii polski.berlin.');
        }
        $folders = $this->portalFolders($usersPid, $taxonomy);
        $rows = $this->pool->getConnectionForTable('pages')->fetchAllAssociative(
            'WITH RECURSIVE tree AS (SELECT uid FROM pages WHERE uid=? AND deleted=0 UNION ALL'
            . ' SELECT p.uid FROM pages p JOIN tree t ON p.pid=t.uid WHERE p.deleted=0 AND p.t3ver_wsid=0)'
            . ' SELECT p.* FROM pages p JOIN tree ON p.uid=tree.uid ORDER BY p.uid',
            [$root],
        );
        $group = $this->uniqueRecord('be_groups', ['pid' => 0, 'title' => self::BE_GROUP]);
        $feGroup = $this->uniqueRecord('fe_groups', ['pid' => $usersPid, 'title' => self::FE_GROUP]);
        $editor = $this->uniqueRecord('be_users', ['pid' => 0, 'username' => self::EDITOR]);
        if ($editor && (!$group || $editor['usergroup'] !== (string)$group['uid'] || (int)$editor['admin'] !== 0
            || trim($editor['db_mountpoints'] . $editor['file_mountpoints'] . $editor['userMods'], ', ') !== '')) {
            throw new \DomainException('Istniejące konto redakcyjne ma inną rolę lub indywidualne uprawnienia. Sprawdź je w Backendzie.');
        }
        $pageFields = [];
        foreach ($rows as $page) {
            $uid = (int)$page['uid'];
            if (!$this->scope->containsPage($uid)) {
                continue;
            }
            $ownerGroup = (int)$page['perms_groupid'];
            if ($ownerGroup > 0 && $ownerGroup !== (int)($group['uid'] ?? 0)
                && $this->pool->getConnectionForTable('be_groups')->select(['uid'], 'be_groups', ['uid' => $ownerGroup, 'deleted' => 0, 'hidden' => 0])->fetchOne()) {
                throw new \DomainException('Strona UID ' . $uid . ' jest przypisana innej aktywnej grupie. Sprawdź jej prawa przed zmianą.');
            }
            $pageFields[$uid] = [
                'perms_group' => $folders[$uid] ?? ((int)$page['doktype'] === 254 ? 0
                    : ($this->pages->isProtected($page, $site) ? 27 : 31)),
                'perms_everybody' => 0,
            ];
        }
        $output->writeln(json_encode([
            'root' => $root, 'storage' => $media->getUid(), 'publicFolders' => self::MEDIA,
            'accountsPid' => $usersPid, 'taxonomyRoot' => (int)$category['uid'], 'pagePermissions' => $pageFields, 'modules' => self::MODULES,
            'existingFrontendGroup' => $feGroup['uid'] ?? 0, 'existingEditorialGroup' => $group['uid'] ?? 0,
            'existingEditorialUser' => $editor['uid'] ?? 0,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if (!$input->getOption('apply')) {
            return self::SUCCESS;
        }
        $password = null;
        if ($input->getOption('create-editor') && !$editor) {
            if (!$input->isInteractive()) {
                throw new \DomainException('Przy tworzeniu konta uruchom polecenie w terminalu interaktywnym.');
            }
            $question = new Question('Hasło początkowe konta redakcyjnego: ');
            $question->setHidden(true)->setHiddenFallback(false);
            $password = $this->getHelper('question')->ask($input, $output, $question);
            if (!is_string($password) || $password === '') {
                throw new \DomainException('Wpisz hasło początkowe konta redakcyjnego.');
            }
        }
        Bootstrap::initializeBackendAuthentication();
        if (!$GLOBALS['BE_USER']->isAdmin()) {
            throw new \DomainException('Wdrożenie wymaga administracyjnego kontekstu TYPO3 CLI.');
        }

        $feUid = $this->save('fe_groups', $feGroup, ['pid' => $usersPid, 'title' => self::FE_GROUP, 'hidden' => 0, 'subgroup' => '']);
        $mountIds = [];
        foreach (self::MEDIA as $folder) {
            $identifier = $media->getUid() . ':/' . $folder . '/';
            $title = 'polski.berlin - ' . $folder;
            $existing = $this->uniqueRecord('sys_filemounts', ['pid' => 0, 'title' => $title]);
            $mountIds[] = $this->save('sys_filemounts', $existing, [
                'pid' => 0, 'title' => $title, 'identifier' => $identifier, 'hidden' => 0, 'read_only' => 0,
            ]);
        }
        $groupId = $this->save('be_groups', $group, $this->groupFields($root, (int)$category['uid'], $mountIds));
        $changes = [];
        foreach ($rows as $page) {
            $uid = (int)$page['uid'];
            if (isset($pageFields[$uid])) {
                $values = $pageFields[$uid] + ['perms_groupid' => $groupId];
                if (array_diff_assoc($values, array_intersect_key($page, $values))) {
                    $changes[$uid] = $values;
                }
            }
        }
        if ($changes) {
            $this->process(['pages' => $changes]);
        }
        $local = $this->settings->loadLocalSettings(PortalScope::SITE) ?? $site->getRawConfiguration()['settings'] ?? [];
        if ((int)($local[DefaultFrontendGroup::SETTING] ?? 0) !== $feUid) {
            $local[DefaultFrontendGroup::SETTING] = $feUid;
            $this->settingsService->writeSettings($site, $local);
            if ((int)($this->settings->loadLocalSettings(PortalScope::SITE)[DefaultFrontendGroup::SETTING] ?? 0) !== $feUid) {
                throw new \DomainException('Nie zapisano UID grupy FE w konfiguracji witryny.');
            }
        }
        $assigned = $this->frontGroup->assignToVerifiedAccounts($feUid);
        $editorId = (int)($editor['uid'] ?? 0);
        if (!$editor && ($password !== null || $input->getOption('prepare-editor'))) {
            $fields = [
                'pid' => 0, 'username' => self::EDITOR, 'realName' => 'redakcja polski.berlin',
                'admin' => 0, 'disable' => (int)($password === null), 'usergroup' => (string)$groupId, 'options' => 3,
            ];
            $editorId = $this->save('be_users', [], $password === null ? $fields : $fields + ['password' => $password]);
        }
        $output->writeln(json_encode([
            'frontendGroupUid' => $feUid, 'accountsAssigned' => $assigned, 'editorialGroupUid' => $groupId, 'editorUid' => $editorId,
            'fileMountUids' => $mountIds, 'pagesUpdated' => count($changes),
        ], JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }

    private function portalFolders(int $usersPid, int $taxonomy): array
    {
        $site = $this->sites->getSiteByIdentifier(PortalScope::SITE);
        $catalog = array_map($this->scope->catalogPid(...), ['event', 'organization', 'place', 'submission']);
        $private = [$usersPid, $this->accounts->pid('interactionsPid'), (int)$site->getSettings()->get('polskiberlin.search.storagePid', 0)];
        $folders = [...$catalog, ...$private, $taxonomy];
        if (min($folders) <= 0 || count(array_unique($folders)) !== count($folders)
            || count(array_filter($folders, $this->scope->containsPage(...))) !== count($folders)) {
            throw new \DomainException('Sprawdź, czy magazyny są rozłączne i należą do polski.berlin.');
        }
        $acl = array_fill_keys($catalog, 17) + array_fill_keys($private, 0) + [$taxonomy => 1];
        $db = $this->pool->getConnectionForTable('pages');
        foreach (array_keys($acl) as $folder) {
            $parent = (int)$db->select(['pid'], 'pages', ['uid' => $folder, 'doktype' => 254, 'deleted' => 0])->fetchOne();
            if ($parent <= 0) {
                throw new \DomainException('Nieprawidłowy folder systemowy UID ' . $folder . '.');
            }
            if ($db->select(['uid'], 'pages', ['uid' => $parent, 'doktype' => 254, 'deleted' => 0])->fetchOne()
                && $this->scope->containsPage($parent)) {
                $acl[$parent] ??= 1;
            }
        }
        return $acl;
    }

    private function groupFields(int $root, int $category, array $mountIds): array
    {
        $write = ['pages', 'tt_content', 'sys_file_reference', 'sys_file_metadata', ...self::CATALOG];
        $fields = [];
        foreach ($write as $table) {
            foreach ($GLOBALS['TCA'][$table]['columns'] as $name => $definition) {
                if (!empty($definition['exclude']) && !in_array($name, [
                    'tsconfig', 'is_siteroot', 'editlock', 'storage_pid', 'module', 'l18n_cfg', 'origin_kind', 'fe_group',
                    'rowDescription', 'tx_polskiberlin_district_code', 'file', 'uid_local', 'uid_foreign', 'tablenames', 'fieldname',
                ], true)) {
                    $fields[] = $table . ':' . $name;
                }
            }
        }
        $types = array_filter(array_keys($GLOBALS['TCA']['tt_content']['types']), static fn($type): bool =>
            in_array($type, self::CONTENT_TYPES, true) || str_starts_with((string)$type, 'polskiberlin_'));
        return [
            'pid' => 0, 'title' => self::BE_GROUP, 'hidden' => 0, 'subgroup' => '',
            'db_mountpoints' => (string)$root, 'file_mountpoints' => implode(',', $mountIds),
            'category_perms' => (string)$category, 'groupMods' => implode(',', self::MODULES),
            'tables_select' => implode(',', [...array_diff($write, ['sys_file_metadata']), 'sys_category']),
            'tables_modify' => implode(',', $write), 'non_exclude_fields' => implode(',', $fields),
            'explicit_allowdeny' => implode(',', array_map(static fn(string $type): string => 'tt_content:CType:' . $type, $types)),
            'pagetypes_select' => '1,4,199,254', 'allowed_languages' => '', 'workspace_perms' => 1,
            'custom_options' => Moderation::PERMISSION,
            'file_permissions' => 'readFolder,writeFolder,addFolder,readFile,writeFile,addFile,renameFile,replaceFile,moveFile,copyFile,deleteFile',
            'TSconfig' => "options.pageTree.hideRootPage = 1\n",
        ];
    }

    private function uniqueRecord(string $table, array $identifiers): array
    {
        $rows = $this->pool->getConnectionForTable($table)
            ->select(['*'], $table, $identifiers + ['deleted' => 0], limit: 2)->fetchAllAssociative();
        if (count($rows) > 1) {
            throw new \DomainException('Znaleziono niejednoznaczny rekord w tabeli ' . $table . '.');
        }
        return $rows[0] ?? [];
    }

    private function save(string $table, array $record, array $fields): int
    {
        $id = (int)($record['uid'] ?? 0);
        if ($id && !array_diff_assoc($fields, array_intersect_key($record, $fields))) {
            return $id;
        }
        $key = $id ?: 'NEWpbpermissions';
        $handler = $this->process([$table => [$key => $fields]]);
        $uid = $id ?: (int)($handler->substNEWwithIDs[$key] ?? 0);
        if ($uid <= 0) {
            throw new \DomainException('TYPO3 nie zapisał rekordu ' . $table . '.');
        }
        return $uid;
    }

    private function process(array $map): DataHandler
    {
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        $handler->start($map, []);
        $handler->process_datamap();
        if ($handler->errorLog !== []) {
            throw new \DomainException('TYPO3 odrzucił zmianę w tabeli ' . array_key_first($map) . '. Sprawdź dziennik TYPO3.');
        }
        return $handler;
    }
}
