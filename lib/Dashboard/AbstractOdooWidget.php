<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Dashboard;

use OCA\OdooDashboard\AppInfo\Application;
use OCA\OdooDashboard\Service\ConnectionService;
use OCA\OdooDashboard\Service\Exception\OdooAccessException;
use OCA\OdooDashboard\Service\Exception\OdooException;
use OCA\OdooDashboard\Service\Exception\OdooNotConfiguredException;
use OCA\OdooDashboard\Service\PanelEngine;
use OCA\OdooDashboard\Service\PresetService;
use OCP\Dashboard\IAPIWidget;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Base class for the Odoo widgets on the Nextcloud home dashboard.
 * Each widget shows the items of one preset (via the universal PanelEngine);
 * Nextcloud renders the items itself (IAPIWidgetV2), so no custom JS.
 */
abstract class AbstractOdooWidget implements IAPIWidget, IAPIWidgetV2, IIconWidget, IButtonWidget {

	public function __construct(
		protected IL10N $l,
		protected IURLGenerator $urlGenerator,
		protected ConnectionService $connectionService,
		protected PresetService $presetService,
		protected PanelEngine $engine,
		protected LoggerInterface $logger,
	) {
	}

	/** The preset whose items this widget shows. */
	abstract protected function presetKey(): string;

	public function getIconClass(): string {
		return 'icon-odoo-dashboard';
	}

	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL(
			$this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')
		);
	}

	public function getUrl(): ?string {
		return $this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index');
	}

	public function load(): void {
	}

	public function getWidgetButtons(string $userId): array {
		return [
			new WidgetButton(
				WidgetButton::TYPE_MORE,
				$this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index'),
				$this->l->t('Open dashboard'),
			),
		];
	}

	public function getItems(string $userId, ?string $since = null, int $limit = 7): array {
		return $this->buildItems($userId, $limit)['items'];
	}

	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$res = $this->buildItems($userId, $limit);
		return new WidgetItems(
			$res['items'],
			count($res['items']) === 0 ? $res['empty'] : '',
		);
	}

	/**
	 * @return array{items: WidgetItem[], empty: string}
	 */
	private function buildItems(string $userId, int $limit): array {
		try {
			$session = $this->connectionService->getSession($userId);
			$preset = $this->presetService->get($this->presetKey());
			if ($preset === null) {
				return ['items' => [], 'empty' => $this->l->t('Nothing to show')];
			}
			$data = $this->engine->fetch($session, $preset['def']);
			$items = [];
			foreach (array_slice($data['items'] ?? [], 0, max(1, $limit)) as $it) {
				$subtitle = (string)($it['subtitle'] ?? '');
				$extra = '';
				if (isset($it['value'])) {
					$extra = $this->formatValue((float)$it['value'], (string)($it['valueFormat'] ?? 'number'));
				}
				if ($extra !== '') {
					$subtitle = $subtitle === '' ? $extra : $subtitle . ' · ' . $extra;
				}
				$items[] = new WidgetItem(
					(string)($it['title'] ?? ''),
					$subtitle,
					(string)($it['link'] ?? ($data['link'] ?? '')),
					$this->getIconUrl(),
				);
			}
			return [
				'items' => $items,
				'empty' => (string)($data['empty'] ?? $this->l->t('Nothing to show')),
			];
		} catch (OdooAccessException) {
			return ['items' => [], 'empty' => $this->l->t('Your Odoo account has no access to this section.')];
		} catch (OdooNotConfiguredException) {
			return ['items' => [], 'empty' => $this->l->t('Odoo is not connected. Enter your details in Personal settings.')];
		} catch (OdooException $e) {
			$this->logger->info('Odoo-widget ' . $this->getId() . ': ' . $e->getMessage());
			return ['items' => [], 'empty' => $this->l->t('This section is not available in Odoo.')];
		} catch (\Throwable $e) {
			$this->logger->info('Odoo-widget ' . $this->getId() . ': ' . $e->getMessage());
			return ['items' => [], 'empty' => $this->l->t('Odoo is not connected. Enter your details in Personal settings.')];
		}
	}

	private function formatValue(float $v, string $format): string {
		if ($format === 'currency') {
			return '€ ' . number_format($v, 0, ',', '.');
		}
		if ($format === 'hours') {
			return rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',') . ' ' . $this->l->t('h');
		}
		return (string)round($v, 2);
	}
}
