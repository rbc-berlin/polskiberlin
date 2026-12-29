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

namespace Rbc\Polskiberlin\Controller;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Account\AccountScope;
use Rbc\Polskiberlin\Backend\{CatalogTca, PortalScope};
use Rbc\Polskiberlin\Domain\Model\ContentSubmission as S;
use Rbc\Polskiberlin\Submission\{ApprovedPhotoPublication, Moderation, Retention, SubmissionInput, SubmissionPhotos, SubmissionQueue, SubmissionSettings};
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\{HtmlResponse, Response};
use TYPO3\CMS\Core\Site\SiteFinder;
use Rbc\Polskiberlin\Frontend\PortalPages;

#[AsController]
final readonly class SubmissionController
{
    private const ROUTE = 'polskiberlin_submissions';
    private const SOURCE_LABELS = ['account' => 'Konto FE', 'anonymous' => 'Anonimowe', 'unknown' => 'Brak danych o źródle', 'purged' => 'Po retencji'];

    public function __construct(private SubmissionQueue $queue, private Moderation $moderation, private SubmissionPhotos $photos,
        private Retention $retention, private PortalScope $scope, private ModuleTemplateFactory $templates, private UriBuilder $uris,
        private FormProtectionFactory $protection, private LoggerInterface $logger, private PortalPages $pages, private SiteFinder $sites,
        private SubmissionSettings $settings, private AccountScope $accounts) {}

    public function overview(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->moderation->canModerate()) {
            return new HtmlResponse('Brak dostępu do zgłoszeń portalu.', 403);
        }
        $q = $request->getQueryParams();
        $uid = (int)($q['submission'] ?? 0);
        $admin = $GLOBALS['BE_USER']->isAdmin();
        $view = $this->templates->create($request);
        $view->setTitle('Zgłoszenia polski.berlin');
        $view->assignMultiple(['base' => $this->url(), 'post' => $this->url([], '.change'),
            'states' => S::STATES, 'types' => S::TYPES, 'actions' => S::ACTIONS, 'filter' => $q, 'sources' => self::SOURCE_LABELS,
            'routeToken' => $this->protection->createFromRequest($request)->generateToken('route', self::ROUTE),
            'admin' => $admin, 'token' => $this->protection->createFromRequest($request)->generateToken(self::ROUTE, 'change')]);
        try {
            $db = $this->queue->db();
            if ($request->getMethod() === 'POST') {
                $input = (array)$request->getParsedBody();
                if (!is_string($input['formToken'] ?? null)
                    || !$this->protection->createFromRequest($request)->validateToken($input['formToken'], self::ROUTE, 'change')) {
                    return new HtmlResponse('Nieprawidłowy token formularza.', 403);
                }
                $uid = (int)($input['submission'] ?? 0);
                $operation = $input['operation'] ?? '';
                if (!$admin && in_array($operation, ['save-settings', 'retention'], true)) {
                    return new HtmlResponse('Ta operacja jest dostępna dla administratora.', 403);
                }
                if ($operation === 'save-settings') {
                    $this->settings->saveRequireLogin(($input['requireLogin'] ?? '') === '1');
                    $view->assign('notice', 'Zapisano ustawienia zgłoszeń.');
                } elseif (($input['operation'] ?? '') === 'retention' && $admin) {
                    $counts = $this->retention->run();
                    $view->assign('notice', 'Wykonano retencję. Zgłoszenia: ' . $counts['zgłoszenia'] . ', pliki: ' . $counts['pliki'] . '.');
                } else {
                    $this->moderation->act($uid, (string)$operation, SubmissionInput::field($input, 'note', 'Notatka redakcji', 6000), ($input['photo'] ?? '') === '1');
                    $view->assign('notice', $operation === 'publish-photo' ? 'Zakończono publikację zdjęcia.' : 'Zapisano decyzję redakcji.');
                }
            }
            $view->assign('requireLogin', $admin && $this->settings->requiresLogin());

            $pid = $this->queue->pid();
            $counts = $db->fetchAllKeyValue('SELECT status,COUNT(*) FROM ' . S::TABLE . ' WHERE pid=? GROUP BY status', [$pid]);
            $view->assign('counts', array_replace(array_fill_keys(array_keys(S::STATES), 0), $counts));
            if ($uid) {
                $row = $this->queue->get($uid);
                $kind = $row['submission_type'];
                $data = json_decode($row['payload'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $source = (int)$row['purged_at'] > 0 ? 'purged' : ((int)$row['submitted_by_fe_user'] > 0 ? 'account' : ($data[S::SOURCE_KEY] ?? 'unknown'));
                $pendingPhoto = $row['status'] === 'accepted' && isset($data[ApprovedPhotoPublication::KEY]);
                unset($data['_original'], $data[S::SOURCE_KEY], $data[ApprovedPhotoPublication::KEY]);
                $table = CatalogTca::PREFIX . $kind;
                $field = $kind === 'event' ? 'title' : 'name';
                $id = (int)($row['resolved_record_uid'] ?: ($row['draft_uid'] ?: $row['target_uid']));
                $items = [];
                if (!empty($data['name'])) {
                    $items = $db->fetchAllAssociative('SELECT uid,' . $field . ' AS name FROM ' . $table . ' WHERE pid=? AND deleted=0 AND ' . $field . ' LIKE ? ORDER BY hidden,uid LIMIT 8',
                        [$this->scope->catalogPid($kind), '%' . mb_substr($data['name'], 0, 80) . '%']);
                    foreach ($items as &$item) {
                        $item['url'] = $this->edit($table, (int)$item['uid'], $uid);
                    }
                }
                $view->assignMultiple(['row' => $row, 'data' => $this->payloadFields($data), 'matches' => $items,
                    'source' => $this->submissionSource($source, (int)$row['submitted_by_fe_user']),
                    'submitter' => $this->submitter($row, $admin),
                    'edit' => $id ? $this->edit($table, $id, $uid) : '', 'back' => $this->url(['submission' => $uid]),
                    'public' => $row['resolved_record_uid'] ? $this->pages->detail($this->sites->getSiteByIdentifier(PortalScope::SITE), $kind, $id) : '',
                    'photoUrl' => $row['attachment_references'] ? $this->url(['submission' => $uid], '.photo') : '',
                    'pendingPhoto' => $pendingPhoto]);
            } else {
                $where = ['pid=?'];
                $params = [$pid];
                $sourceExpression = "CASE WHEN purged_at>0 THEN 'purged' WHEN submitted_by_fe_user>0 THEN 'account'
                    WHEN JSON_VALID(payload) THEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload, '$." . S::SOURCE_KEY . "')), 'unknown')
                    ELSE 'unknown' END";
                $source = $q['source'] ?? '';
                if (is_string($source) && isset(self::SOURCE_LABELS[$source])) {
                    $where[] = $sourceExpression . '=?';
                    $params[] = $source;
                }
                $submitterUid = filter_var($q['submitter'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($submitterUid) {
                    $where[] = 'submitted_by_fe_user=?';
                    $params[] = $submitterUid;
                }
                $search = is_string($q['q'] ?? null) ? mb_substr(trim($q['q']), 0, 100) : '';
                if ($search !== '') {
                    if (ctype_digit(ltrim($search, '#')) && strlen(ltrim($search, '#')) <= 10) {
                        $where[] = 'uid=?';
                        $params[] = (int)ltrim($search, '#');
                    } else {
                        $where[] = "CASE WHEN JSON_VALID(payload) THEN JSON_UNQUOTE(COALESCE("
                            . "JSON_EXTRACT(payload, '$.proposed_name'), JSON_EXTRACT(payload, '$.name'))) END LIKE ? ESCAPE '!'";
                        $params[] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                    }
                }
                foreach (['status' => S::STATES, 'submission_type' => S::TYPES, 'action' => S::ACTIONS] as $key => $allowed) {
                    if (is_string($q[$key] ?? null) && isset($allowed[$q[$key]])) {
                        $where[] = $db->quoteIdentifier($key) . '=?';
                        $params[] = $q[$key];
                    }
                }
                foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
                    if (empty($q[$key])) {
                        continue;
                    }
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$q[$key], new \DateTimeZone('Europe/Berlin'));
                    if (!$date || $date->format('Y-m-d') !== $q[$key]) {
                        throw new \DomainException('Sprawdź datę filtra.');
                    }
                    $where[] = 'crdate' . $op . '?';
                    $params[] = ($key === 'to' ? $date->modify('+1 day') : $date)->getTimestamp();
                }
                $page = max(0, min(1000000, (int)($q['p'] ?? 0)));
                $rows = $db->fetchAllAssociative('SELECT uid,crdate,status,submission_type,action,submitted_by_fe_user,' . $sourceExpression . ' AS submission_source FROM ' . S::TABLE . ' WHERE ' . implode(' AND ', $where)
                    . ' ORDER BY crdate DESC,uid DESC LIMIT 31 OFFSET ' . ($page * 30), $params);
                $filters = array_intersect_key($q, array_flip(['from', 'to', 'status', 'action', 'submission_type', 'source', 'submitter', 'q']));
                $view->assignMultiple(['next' => count($rows) > 30 ? $this->url($filters + ['p' => $page + 1]) : '',
                    'prev' => $page ? $this->url($filters + ['p' => $page - 1]) : '']);
                $rows = array_slice($rows, 0, 30);
                foreach ($rows as &$r) {
                    $r['url'] = $this->url(['submission' => $r['uid']]);
                    $r['source'] = $this->submissionSource($r['submission_source'], (int)$r['submitted_by_fe_user']);
                    unset($r['submitted_by_fe_user']);
                    $r['overdue'] = in_array($r['status'], ['new', 'in_review'], true) && $r['crdate'] < time() - 90 * 86400;
                }
                $view->assign('rows', $rows);
            }
        } catch (\DomainException $e) {
            $view->assignMultiple(['error' => $e->getMessage(), 'back' => $this->url($uid ? ['submission' => $uid] : [])]);
        } catch (\Throwable $e) {
            $this->logger->error('Błąd moderacji polski.berlin.', ['error' => $e::class, 'code' => $e->getCode()]);
            $view->assign('error', 'Operacja nie powiodła się. Sprawdź konfigurację modułu i dziennik TYPO3.');
        }
        return $view->renderResponse('Submission/Index')->withHeader('Cache-Control', 'private, no-store');
    }

    private function submissionSource(string $source, int $author): string
    {
        if ($source === 'account' && $author === 0) {
            return 'Konto FE (odłączone)';
        }
        return self::SOURCE_LABELS[$source] ?? self::SOURCE_LABELS['unknown'];
    }

    private function submitter(array $submission, bool $admin): array
    {
        $uid = (int)$submission['submitted_by_fe_user'];
        if ($uid <= 0) {
            return [];
        }
        // Profil odczytujemy wyłącznie dla autora zgłoszenia pobranego z kolejki portalu.
        $profile = $this->accounts->db()->fetchAssociative(
            'SELECT uid,first_name,last_name,email FROM fe_users WHERE uid=? AND pid=? AND deleted=0 AND tx_polskiberlin_email IS NOT NULL',
            [$uid, $this->accounts->pid()],
        );
        if (!$profile) {
            return [];
        }
        $profile['displayName'] = trim($profile['first_name'] . ' ' . $profile['last_name']);
        $profile['recordUrl'] = $admin ? (string)$this->uris->buildUriFromRoute('show_item', [
            'table' => 'fe_users', 'uid' => $uid, 'returnUrl' => $this->url(['submission' => (int)$submission['uid']]),
        ]) : '';
        $profile['filterUrl'] = $this->url(['submitter' => $uid]);
        return $profile;
    }

    public function photo(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->moderation->canModerate()) {
            return new HtmlResponse('', 403);
        }
        try {
            $file = $this->photos->attachment($this->queue->get((int)($request->getQueryParams()['submission'] ?? 0)));
        } catch (\DomainException) {
            return new HtmlResponse('', 404);
        }
        if (!$file) {
            return new HtmlResponse('', 404);
        }
        $response = new Response();
        $response->getBody()->write($this->photos->attachmentContents($file));
        return $response->withHeader('Content-Type', $file->getMimeType())->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, no-store')->withHeader('Content-Security-Policy', "default-src 'none'");
    }

    private function url(array $params = [], string $suffix = ''): string
    {
        return (string)$this->uris->buildUriFromRoute(self::ROUTE . $suffix, $params);
    }

    private function edit(string $table, int $id, int $submission): string
    {
        return (string)$this->uris->buildUriFromRoute('record_edit', ['edit' => [$table => [$id => 'edit']], 'returnUrl' => $this->url(['submission' => $submission])]);
    }

    private static function venueLabel(array $venue): string
    {
        return implode(', ', array_filter($venue, static fn($value): bool => is_string($value) && $value !== ''));
    }

    private function payloadFields(array $data): array
    {
        $labels = ['name' => 'Nazwa', 'description' => 'Opis lub proponowana zmiana', 'website_url' => 'Strona WWW', 'format' => 'Format',
            'location' => 'Miejsce', 'online_url' => 'Link online', 'terms' => 'Terminy', 'topic' => 'Tematyka', 'audience' => 'Odbiorcy', 'price' => 'Cena',
            'organizer' => 'Organizator', 'type_hint' => 'Proponowany typ', 'activity_districts' => 'Dzielnice', 'street' => 'Ulica',
            'accessibility_note' => 'Dostępność', 'public_email' => 'Publiczny e-mail', 'public_phone' => 'Publiczny telefon',
            'proposed_name' => 'Proponowana nazwa', 'proposed_description' => 'Proponowany opis'];
        $result = [];
        foreach ($data as $key => $value) {
            if ($key === 'venue') {
                $key = 'Adres zgłoszenia';
                $value = self::venueLabel($value);
            }
            if ($key === 'terms') {
                $lines = [];
                foreach ($value as $term) {
                    $zone = new \DateTimeZone('Europe/Berlin');
                    $start = (new \DateTimeImmutable('@' . $term['starts_at']))->setTimezone($zone);
                    $end = isset($term['ends_at']) ? (new \DateTimeImmutable('@' . $term['ends_at']))->setTimezone($zone) : null;
                    $format = $term['all_day'] ? 'd.m.Y' : 'd.m.Y H:i T';
                    $last = $term['all_day'] ? $end?->modify('-1 day') : $end;
                    $line = $start->format($format);
                    if ($last && $last->format($format) !== $line) {
                        $line .= ' - ' . $last->format($format);
                    }
                    $lines[] = $line . ($term['all_day'] ? ' (całodniowe)' : '')
                        . (!empty($term['venue']) ? ' | ' . self::venueLabel($term['venue']) : '');
                }
                $value = implode("\n", $lines);
            }
            if ($value !== '' && $value !== []) {
                $result[$labels[$key] ?? $key] = is_array($value) ? implode(', ', $value) : $value;
            }
        }
        return $result;
    }
}
