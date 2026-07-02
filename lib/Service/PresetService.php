<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Openworx <info@openworx.nl>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\OdooDashboard\Service;

use OCP\IL10N;

/**
 * Ready-made panel definitions ("presets") for the universal PanelEngine.
 *
 * Each preset: title, icon, description, modules (required Odoo modules) and def
 * (the engine schema). The defs always run on the user's own Odoo session;
 * Odoo therefore enforces the access rights itself.
 *
 * The default layout (defaultKeys) only uses the core mail module,
 * which is present in every Odoo installation.
 */
class PresetService {
	public function __construct(
		private IL10N $l,
	) {
	}

	public function has(string $key): bool {
		return isset($this->all()[$key]);
	}

	public function get(string $key): ?array {
		return $this->all()[$key] ?? null;
	}

	/** Keys of the minimal default layout. */
	public function defaultKeys(): array {
		return ['activities', 'discussions'];
	}

	/**
	 * All presets, in gallery order.
	 * @return array<string,array{title:string,icon:string,description:string,modules:string[],def:array}>
	 */
	public function all(): array {
		$l = $this->l;
		return [
			'activities' => [
				'title' => $l->t('Open activities'),
				'icon' => 'check',
				'description' => $l->t('Your open Odoo activities: overdue, today and planned.'),
				'modules' => [],
				'def' => [
					'model' => 'mail.activity',
					'domain' => [['user_id', '=', '{uid}']],
					'stats' => [
						['label' => $l->t('Overdue'), 'extraDomain' => [['date_deadline', '<', '{today}']], 'format' => 'count', 'tone' => 'danger'],
						['label' => $l->t('Today'), 'extraDomain' => [['date_deadline', '=', '{today}']], 'format' => 'count', 'tone' => 'warning'],
						['label' => $l->t('Planned'), 'extraDomain' => [['date_deadline', '>', '{today}']], 'format' => 'count'],
					],
					'fields' => [
						'title' => 'summary',
						'titleFallback' => 'activity_type_id',
						'subtitle' => [['field' => 'activity_type_id'], ['field' => 'res_name']],
						'date' => 'date_deadline',
						'linkModel' => 'res_model',
						'linkId' => 'res_id',
					],
					'dateTone' => true,
					'order' => 'date_deadline asc',
					'limit' => 10,
					'modelLink' => false,
					'empty' => $l->t('No open activities.'),
				],
			],
			'discussions' => [
				'title' => $l->t('Discussions'),
				'icon' => 'chat',
				'description' => $l->t('Unread messages from your Odoo inbox.'),
				'modules' => [],
				'def' => [
					'model' => 'mail.message',
					'domain' => [['needaction', '=', true]],
					'stats' => [
						['label' => $l->t('Unread'), 'format' => 'count', 'tone' => 'warning'],
					],
					'fields' => [
						'title' => 'record_name',
						'titleFallback' => 'subject',
						'subtitle' => [['field' => 'author_id'], ['field' => 'preview']],
						'date' => 'date',
						'linkModel' => 'model',
						'linkId' => 'res_id',
					],
					'order' => 'date desc',
					'limit' => 10,
					'modelLink' => false,
					'empty' => $l->t('No unread messages.'),
				],
			],
			'contacts' => [
				'title' => $l->t('New contacts'),
				'icon' => 'people',
				'description' => $l->t('Recently added contacts and customers.'),
				'modules' => [],
				'def' => [
					'model' => 'res.partner',
					'domain' => [['parent_id', '=', false]],
					'stats' => [
						['label' => $l->t('Total'), 'format' => 'count'],
						['label' => $l->t('New this month'), 'extraDomain' => [['create_date', '>=', '{month_start}']], 'format' => 'count', 'tone' => 'success'],
					],
					'fields' => [
						'title' => 'name',
						'subtitle' => [['field' => 'email'], ['field' => 'city']],
						'date' => 'create_date',
					],
					'order' => 'create_date desc',
					'limit' => 10,
					'empty' => $l->t('No contacts.'),
				],
			],
			'crm' => [
				'title' => $l->t('CRM pipeline'),
				'icon' => 'target',
				'description' => $l->t('Your open opportunities with expected revenue per stage.'),
				'modules' => ['crm'],
				'def' => [
					'model' => 'crm.lead',
					'domain' => [['type', '=', 'opportunity'], ['user_id', '=', '{uid}']],
					'stats' => [
						['label' => $l->t('Opportunities'), 'format' => 'count'],
						['label' => $l->t('Expected revenue'), 'agg' => ['field' => 'expected_revenue', 'op' => 'sum'], 'format' => 'currency', 'tone' => 'success'],
					],
					'groups' => ['groupBy' => 'stage_id', 'agg' => ['field' => 'expected_revenue', 'op' => 'sum'], 'format' => 'currency'],
					'fields' => [
						'title' => 'name',
						'subtitle' => [['field' => 'stage_id'], ['field' => 'probability', 'percent' => true], ['field' => 'partner_id']],
						'value' => 'expected_revenue',
						'valueFormat' => 'currency',
					],
					'order' => 'expected_revenue desc',
					'limit' => 10,
					'empty' => $l->t('No open opportunities.'),
				],
			],
			'leads' => [
				'title' => $l->t('Leads'),
				'icon' => 'bulb',
				'description' => $l->t('New and unassigned leads (not yet an opportunity).'),
				'modules' => ['crm'],
				'def' => [
					'model' => 'crm.lead',
					'domain' => ['|', ['user_id', '=', '{uid}'], ['user_id', '=', false], ['type', '=', 'lead']],
					'stats' => [
						['label' => $l->t('Leads'), 'format' => 'count'],
						['label' => $l->t('Unassigned'), 'extraDomain' => [['user_id', '=', false]], 'format' => 'count', 'tone' => 'warning'],
					],
					'fields' => [
						'title' => 'name',
						'subtitle' => [['field' => 'partner_name'], ['field' => 'contact_name'], ['field' => 'email_from']],
						'date' => 'create_date',
					],
					'order' => 'create_date desc',
					'limit' => 10,
					'empty' => $l->t('No leads.'),
				],
			],
			'sales' => [
				'title' => $l->t('Sales'),
				'icon' => 'cart',
				'description' => $l->t('Your quotations and confirmed sales orders.'),
				'modules' => ['sale_management'],
				'def' => [
					'model' => 'sale.order',
					'domain' => [['user_id', '=', '{uid}']],
					'stats' => [
						['label' => $l->t('Quotations'), 'extraDomain' => [['state', 'in', ['draft', 'sent']]], 'format' => 'count'],
						['label' => $l->t('Quotation value'), 'extraDomain' => [['state', 'in', ['draft', 'sent']]], 'agg' => ['field' => 'amount_total', 'op' => 'sum'], 'format' => 'currency'],
						['label' => $l->t('Orders'), 'extraDomain' => [['state', '=', 'sale']], 'format' => 'count'],
						['label' => $l->t('Order revenue'), 'extraDomain' => [['state', '=', 'sale']], 'agg' => ['field' => 'amount_total', 'op' => 'sum'], 'format' => 'currency', 'tone' => 'success'],
					],
					'fields' => [
						'title' => [['field' => 'name'], ['field' => 'partner_id']],
						'titleJoin' => ' — ',
						'subtitle' => 'state',
						'value' => 'amount_total',
						'valueFormat' => 'currency',
						'date' => 'date_order',
					],
					'labelMap' => [
						'state' => [
							'draft' => $l->t('Draft'), 'sent' => $l->t('Sent'), 'sale' => $l->t('Confirmed'),
							'done' => $l->t('Locked'), 'cancel' => $l->t('Cancelled'),
						],
					],
					'order' => 'date_order desc',
					'limit' => 10,
					'empty' => $l->t('No sales orders for you.'),
				],
			],
			'finance' => [
				'title' => $l->t('Invoices'),
				'icon' => 'invoice',
				'description' => $l->t('Outstanding customer invoices assigned to you.'),
				'modules' => ['account'],
				'def' => [
					'model' => 'account.move',
					'domain' => [
						['move_type', '=', 'out_invoice'],
						['state', '=', 'posted'],
						['payment_state', 'in', ['not_paid', 'partial']],
						['invoice_user_id', '=', '{uid}'],
					],
					'stats' => [
						['label' => $l->t('Outstanding'), 'agg' => ['field' => 'amount_residual', 'op' => 'sum'], 'format' => 'currency'],
						['label' => $l->t('Invoices'), 'format' => 'count'],
						['label' => $l->t('Overdue'), 'extraDomain' => [['invoice_date_due', '<', '{today}']], 'agg' => ['field' => 'amount_residual', 'op' => 'sum'], 'format' => 'currency', 'tone' => 'danger'],
					],
					'fields' => [
						'title' => [['field' => 'name'], ['field' => 'partner_id']],
						'titleJoin' => ' — ',
						'subtitle' => [['field' => 'payment_state'], ['field' => 'invoice_date_due', 'prefix' => $l->t('due') . ' ']],
						'value' => 'amount_residual',
						'valueFormat' => 'currency',
						'date' => 'invoice_date_due',
					],
					'labelMap' => [
						'payment_state' => [
							'not_paid' => $l->t('Not paid'), 'partial' => $l->t('Partially paid'),
							'in_payment' => $l->t('In payment'), 'paid' => $l->t('Paid'),
						],
					],
					'dateTone' => true,
					'order' => 'invoice_date_due asc',
					'limit' => 10,
					'empty' => $l->t('No outstanding invoices.'),
				],
			],
			'finance_company' => [
				'title' => $l->t('Invoices (company)'),
				'icon' => 'euro',
				'description' => $l->t('All outstanding customer invoices of the company.'),
				'modules' => ['account'],
				'def' => [
					'model' => 'account.move',
					'domain' => [
						['move_type', '=', 'out_invoice'],
						['state', '=', 'posted'],
						['payment_state', 'in', ['not_paid', 'partial']],
					],
					'stats' => [
						['label' => $l->t('Outstanding'), 'agg' => ['field' => 'amount_residual', 'op' => 'sum'], 'format' => 'currency'],
						['label' => $l->t('Invoices'), 'format' => 'count'],
						['label' => $l->t('Overdue'), 'extraDomain' => [['invoice_date_due', '<', '{today}']], 'agg' => ['field' => 'amount_residual', 'op' => 'sum'], 'format' => 'currency', 'tone' => 'danger'],
					],
					'fields' => [
						'title' => [['field' => 'name'], ['field' => 'partner_id']],
						'titleJoin' => ' — ',
						'subtitle' => [['field' => 'payment_state'], ['field' => 'invoice_date_due', 'prefix' => $l->t('due') . ' ']],
						'value' => 'amount_residual',
						'valueFormat' => 'currency',
						'date' => 'invoice_date_due',
					],
					'labelMap' => [
						'payment_state' => [
							'not_paid' => $l->t('Not paid'), 'partial' => $l->t('Partially paid'),
							'in_payment' => $l->t('In payment'), 'paid' => $l->t('Paid'),
						],
					],
					'dateTone' => true,
					'order' => 'invoice_date_due asc',
					'limit' => 10,
					'empty' => $l->t('No outstanding invoices.'),
				],
			],
			'purchase' => [
				'title' => $l->t('Purchasing'),
				'icon' => 'box',
				'description' => $l->t('Requests for quotation and confirmed purchase orders.'),
				'modules' => ['purchase'],
				'def' => [
					'model' => 'purchase.order',
					'domain' => [['state', '!=', 'cancel']],
					'stats' => [
						['label' => $l->t('Requests for quotation'), 'extraDomain' => [['state', 'in', ['draft', 'sent']]], 'format' => 'count'],
						['label' => $l->t('Confirmed'), 'extraDomain' => [['state', '=', 'purchase']], 'format' => 'count'],
						['label' => $l->t('Purchase value'), 'extraDomain' => [['state', '=', 'purchase']], 'agg' => ['field' => 'amount_total', 'op' => 'sum'], 'format' => 'currency'],
					],
					'fields' => [
						'title' => [['field' => 'name'], ['field' => 'partner_id']],
						'titleJoin' => ' — ',
						'subtitle' => 'state',
						'value' => 'amount_total',
						'valueFormat' => 'currency',
						'date' => 'date_order',
					],
					'labelMap' => [
						'state' => [
							'draft' => $l->t('Request for quotation'), 'sent' => $l->t('Sent'), 'to approve' => $l->t('To approve'),
							'purchase' => $l->t('Confirmed'), 'done' => $l->t('Locked'), 'cancel' => $l->t('Cancelled'),
						],
					],
					'order' => 'date_order desc',
					'limit' => 10,
					'empty' => $l->t('No purchase orders.'),
				],
			],
			'deliveries' => [
				'title' => $l->t('Deliveries & receipts'),
				'icon' => 'truck',
				'description' => $l->t('Open warehouse deliveries and receipts.'),
				'modules' => ['stock'],
				'def' => [
					'model' => 'stock.picking',
					'domain' => [['state', 'not in', ['done', 'cancel']]],
					'stats' => [
						['label' => $l->t('To deliver'), 'extraDomain' => [['picking_type_code', '=', 'outgoing']], 'format' => 'count', 'tone' => 'warning'],
						['label' => $l->t('To receive'), 'extraDomain' => [['picking_type_code', '=', 'incoming']], 'format' => 'count'],
					],
					'fields' => [
						'title' => [['field' => 'name'], ['field' => 'partner_id']],
						'titleJoin' => ' — ',
						'subtitle' => [['field' => 'picking_type_code'], ['field' => 'state']],
						'date' => 'scheduled_date',
					],
					'labelMap' => [
						'picking_type_code' => [
							'outgoing' => $l->t('Delivery'), 'incoming' => $l->t('Receipt'), 'internal' => $l->t('Internal transfer'),
						],
						'state' => [
							'draft' => $l->t('Draft'), 'waiting' => $l->t('Waiting'), 'confirmed' => $l->t('Waiting'),
							'assigned' => $l->t('Ready'),
						],
					],
					'dateTone' => true,
					'order' => 'scheduled_date asc',
					'limit' => 10,
					'empty' => $l->t('No open transfers.'),
				],
			],
			'calendar' => [
				'title' => $l->t('Calendar'),
				'icon' => 'calendar',
				'description' => $l->t('Your upcoming appointments from the Odoo calendar.'),
				'modules' => ['calendar'],
				'def' => [
					'model' => 'calendar.event',
					'domain' => [['start', '>=', '{now}'], ['partner_ids', 'in', ['{partner_id}']]],
					'stats' => [
						['label' => $l->t('Upcoming'), 'format' => 'count'],
					],
					'fields' => [
						'title' => 'name',
						'subtitle' => [['field' => 'location', 'prefix' => '📍 ']],
						'date' => 'start',
						'allday' => 'allday',
					],
					'order' => 'start asc',
					'limit' => 10,
					'linkView' => 'calendar',
					'empty' => $l->t('No upcoming events.'),
				],
			],
			'projects' => [
				'title' => $l->t('Projects & tasks'),
				'icon' => 'project',
				'description' => $l->t('Open tasks assigned to you, per project.'),
				'modules' => ['project'],
				'def' => [
					'model' => 'project.task',
					'domain' => [['user_ids', 'in', ['{uid}']], ['stage_id.fold', '=', false]],
					'stats' => [
						['label' => $l->t('Open tasks'), 'format' => 'count'],
					],
					'groups' => ['groupBy' => 'project_id'],
					'fields' => [
						'title' => 'name',
						'subtitle' => 'project_id',
						'date' => 'date_deadline',
					],
					'dateTone' => true,
					'order' => 'date_deadline asc',
					'limit' => 10,
					'empty' => $l->t('No open tasks.'),
				],
			],
			'timesheets' => [
				'title' => $l->t('Timesheets'),
				'icon' => 'clock',
				'description' => $l->t('Your logged hours this week and this month.'),
				'modules' => ['hr_timesheet'],
				'def' => [
					'model' => 'account.analytic.line',
					'domain' => [['user_id', '=', '{uid}'], ['project_id', '!=', false]],
					'stats' => [
						['label' => $l->t('This week'), 'extraDomain' => [['date', '>=', '{week_start}']], 'agg' => ['field' => 'unit_amount', 'op' => 'sum'], 'format' => 'hours'],
						['label' => $l->t('This month'), 'extraDomain' => [['date', '>=', '{month_start}']], 'agg' => ['field' => 'unit_amount', 'op' => 'sum'], 'format' => 'hours'],
					],
					'groups' => ['groupBy' => 'project_id', 'extraDomain' => [['date', '>=', '{week_start}']], 'agg' => ['field' => 'unit_amount', 'op' => 'sum'], 'format' => 'hours'],
					'fields' => [
						'title' => 'name',
						'titleFallback' => 'task_id',
						'subtitle' => 'project_id',
						'value' => 'unit_amount',
						'valueFormat' => 'hours',
						'date' => 'date',
						'recordLink' => false,
					],
					'order' => 'date desc',
					'limit' => 10,
					'modelLink' => false,
					'empty' => $l->t('No hours logged yet.'),
				],
			],
			'helpdesk' => [
				'title' => $l->t('Helpdesk'),
				'icon' => 'lifebuoy',
				'description' => $l->t('Your open helpdesk tickets (OCA module helpdesk_mgmt).'),
				'modules' => ['helpdesk_mgmt'],
				'def' => [
					'model' => 'helpdesk.ticket',
					'domain' => [['user_id', '=', '{uid}'], ['stage_id.closed', '=', false]],
					'stats' => [
						['label' => $l->t('Open tickets'), 'format' => 'count'],
					],
					'groups' => ['groupBy' => 'stage_id'],
					'fields' => [
						'title' => [['field' => 'number'], ['field' => 'name']],
						'titleJoin' => ' · ',
						'subtitle' => [['field' => 'stage_id'], ['field' => 'priority'], ['field' => 'partner_id']],
					],
					'labelMap' => [
						'priority' => [
							'0' => $l->t('Low'), '1' => $l->t('Normal'), '2' => $l->t('High'), '3' => $l->t('Urgent'),
						],
					],
					'toneBy' => ['field' => 'priority', 'map' => ['3' => 'danger', '2' => 'warning']],
					'order' => 'priority desc',
					'limit' => 10,
					'empty' => $l->t('No open tickets.'),
				],
			],
		];
	}
}
