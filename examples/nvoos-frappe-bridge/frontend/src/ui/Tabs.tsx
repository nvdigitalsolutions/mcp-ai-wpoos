// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Accessible tab strip for the bridge shell.
 *
 * Renders one button per tab with the ARIA tab roles the shell needs; the
 * shell owns which tabs exist, so a non-manager never sees the admin ones.
 */

export interface TabDefinition {
	id: string;
	label: string;
}

interface TabsProps {
	tabs: TabDefinition[];
	active: string;
	onChange: (id: string) => void;
}

export function Tabs({ tabs, active, onChange }: TabsProps) {
	return (
		<div role="tablist" aria-label="NV oOS views" className="flex gap-1">
			{tabs.map((tab) => {
				const selected = tab.id === active;
				return (
					<button
						key={tab.id}
						type="button"
						role="tab"
						id={`tab-${tab.id}`}
						aria-selected={selected}
						aria-controls={`panel-${tab.id}`}
						tabIndex={selected ? 0 : -1}
						onClick={() => onChange(tab.id)}
						className={
							selected
								? 'rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white'
								: 'rounded-md px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100'
						}
					>
						{tab.label}
					</button>
				);
			})}
		</div>
	);
}
