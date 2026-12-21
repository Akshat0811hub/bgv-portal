<style>
@page { margin: 28px 32px 42px; }
* { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
body { color: #1e293b; font-size: 9.5px; line-height: 1.45; margin: 0; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
thead { display: table-header-group; }
tr { page-break-inside: avoid; }

/* Cover Page Top Brand Header */
.cover-brand-wrap { margin-bottom: 10px; }
.cover-brand-title { font-size: 16px; font-weight: bold; color: #0f2044; letter-spacing: 0.3px; }
.cover-brand-title span { color: #0d9488; }
.cover-brand-sub { font-size: 7.5px; color: #64748b; letter-spacing: 0.6px; margin-top: 1px; }

/* Split Navy + Teal Hero Banner (Page 1) */
.hero-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
.hero-left { background: #0f2044; color: #ffffff; padding: 14px 16px; width: 65%; vertical-align: middle; }
.hero-left .hero-main { font-size: 11px; font-weight: bold; letter-spacing: 0.3px; margin: 0 0 3px; }
.hero-left .hero-sub { font-size: 9px; color: #e2e8f0; margin: 0; font-weight: bold; }
.hero-right { background: #0d766e; color: #ffffff; padding: 14px 14px; width: 35%; text-align: right; vertical-align: middle; font-size: 8.5px; font-weight: bold; line-height: 1.45; }

/* Running Header Box (Page 2+) */
.running-header { width: 100%; border-collapse: collapse; margin-bottom: 12px; border: 1px solid #cbd5e1; }
.running-header td { padding: 7px 10px; vertical-align: middle; border: 1px solid #cbd5e1; }
.running-header .rh-left { width: 56%; }
.running-header .rh-left strong { display: block; font-size: 8.5px; color: #0f2044; letter-spacing: 0.2px; }
.running-header .rh-left span { font-size: 8px; color: #334155; font-weight: bold; }
.running-header .rh-right { width: 44%; text-align: right; font-size: 8px; color: #334155; line-height: 1.4; }

/* Dark Navy Section Bar */
.section-bar { width: 100%; border-collapse: collapse; margin: 12px 0 10px; page-break-after: avoid; }
.section-bar td { background: #0f2044; color: #ffffff; padding: 8px 12px; font-size: 9.5px; font-weight: bold; letter-spacing: 0.3px; vertical-align: middle; }
.section-bar .sb-right { text-align: right; color: #99f6e4; font-size: 8.5px; width: 30%; }

/* Key-Value Report Details Table */
.details-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
.details-table td { border: 1px solid #94a3b8; padding: 7px 9px; vertical-align: middle; word-wrap: break-word; font-size: 9px; }
.details-table .dt-label { background: #f1f5f9; font-weight: bold; color: #0f2044; width: 22%; }
.details-table .dt-val { background: #ffffff; color: #1e293b; width: 28%; }

/* Overall Case Outcome Callout */
.outcome-box { border: 1.5px solid #16a34a; background: #dcfce7; padding: 10px 12px; margin: 12px 0; }
.outcome-box .outcome-title { font-size: 9px; font-weight: bold; margin: 0 0 5px; letter-spacing: 0.2px; }
.outcome-box p { margin: 0; font-size: 8.5px; color: #1e293b; line-height: 1.5; }
.outcome-pills { margin-top: 6px; font-size: 8px; font-weight: bold; color: #0f2044; }

/* 6-Column Severity Grid Legend */
.legend-grid { width: 100%; border-collapse: collapse; margin-top: 8px; }
.legend-grid th { background: #e2e8f0; color: #0f2044; font-size: 8px; font-weight: bold; padding: 6px 5px; border: 1px solid #94a3b8; text-align: center; }
.legend-grid .lg-color { color: #ffffff; font-size: 8px; font-weight: bold; padding: 5px 4px; border: 1px solid #94a3b8; text-align: center; letter-spacing: 0.3px; }
.legend-grid .lg-desc { background: #ffffff; color: #1e293b; font-size: 7.5px; padding: 6px 5px; border: 1px solid #94a3b8; vertical-align: top; line-height: 1.35; }

/* Executive Summary & Comparison Tables */
.summary-table, .comparison-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
.summary-table th, .comparison-table th { background: #e2e8f0; color: #0f2044; font-size: 8.5px; font-weight: bold; padding: 7px 8px; border: 1px solid #94a3b8; text-align: left; }
.summary-table td, .comparison-table td { padding: 7px 8px; border: 1px solid #94a3b8; vertical-align: top; font-size: 8.5px; word-wrap: break-word; }
.summary-table .sr-col { text-align: center; font-weight: bold; color: #0f2044; background: #f8fafc; }
.summary-table .sev-col { text-align: center; font-weight: bold; font-size: 8px; letter-spacing: 0.2px; }
.comparison-table .param-col { background: #f8fafc; font-weight: bold; color: #0f2044; }
.comparison-table .audit-subhead td { background: #cbd5e1; color: #0f2044; font-weight: bold; font-size: 8px; letter-spacing: 0.2px; }

/* Callout / Next Page Bar */
.next-bar { width: 100%; border-collapse: collapse; margin-top: 10px; }
.next-bar td { border: 1px solid #94a3b8; padding: 7px 10px; font-size: 8.5px; vertical-align: middle; }
.next-bar .nb-left { background: #f8fafc; color: #1e293b; font-weight: bold; }
.next-bar .nb-right { background: #e2e8f0; color: #1d4ed8; font-weight: bold; text-align: center; width: 22%; }

/* Escalation / Sign-off Tables */
.support-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
.support-table th { background: #e2e8f0; color: #0f2044; font-size: 8.5px; font-weight: bold; padding: 7px 9px; border: 1px solid #94a3b8; text-align: left; }
.support-table td { border: 1px solid #94a3b8; padding: 7px 9px; font-size: 8.5px; vertical-align: top; }
.support-table .st-label { background: #f8fafc; font-weight: bold; color: #0f2044; width: 32%; }

/* Disclaimer Box */
.disclaimer-box { border: 1px solid #94a3b8; background: #ffffff; padding: 10px 12px; margin-bottom: 12px; font-size: 8.5px; line-height: 1.5; color: #1e293b; }
.disclaimer-box p { margin: 0 0 8px; }
.disclaimer-box p:last-child { margin-bottom: 0; }

/* Signoff Cards */
.signoff-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
.signoff-table th { background: #e2e8f0; color: #0d766e; font-size: 8.5px; font-weight: bold; padding: 7px 10px; border: 1px solid #94a3b8; text-align: left; }
.signoff-table td { border: 1px solid #94a3b8; padding: 10px; font-size: 8.5px; line-height: 1.5; vertical-align: top; }

/* Document List & Miscellaneous */
.doc-box { margin-top: 10px; }
.file-row { border-bottom: 1px solid #cbd5e1; padding: 6px 0; font-size: 8.5px; word-wrap: break-word; page-break-inside: avoid; }
.original-link { color: #0d766e; text-decoration: underline; font-size: 8px; }
.evidence-included { color: #166534; font-size: 8px; font-weight: bold; }
.evidence-linked { color: #92400e; font-size: 8px; font-weight: bold; }
.muted { color: #64748b; font-size: 8px; }
.empty { color: #64748b; padding: 10px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 8.5px; }
.page-break { page-break-before: always; }
.company-footer { text-align: center; margin-top: 18px; font-size: 8px; color: #475569; line-height: 1.6; }
</style>
