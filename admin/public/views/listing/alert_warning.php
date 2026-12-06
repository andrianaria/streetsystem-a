<?php
include_once($_SERVER['DOCUMENT_ROOT'] . "/php/inc.func.php");
?>

<div style="height:100%;margin:0 0 0 5px;">
    <?php
    echo_err();
    echo_res();
    ?>
    <style>
        .alert-warning-page .panel-heading { border-bottom:1px solid #eef2f7; }
        .alert-toolbar { display:flex; flex-wrap:wrap; gap:16px; align-items:flex-end; margin-bottom:18px; }
        .alert-toolbar .field { min-width:240px; }
        .alert-summary-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom:18px; }
        .alert-card { border:1px solid #e5e7eb; border-radius:16px; background:#fff; padding:18px 20px; box-shadow:0 10px 30px rgba(15,23,42,.05); }
        .alert-card .label { display:block; color:#6b7280; font-size:12px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; margin-bottom:8px; }
        .alert-card .value { display:block; color:#0f172a; font-size:28px; font-weight:800; line-height:1.1; }
        .alert-card .hint { display:block; color:#64748b; font-size:12px; margin-top:8px; }
        .outlet-alert-card { border:1px solid #e5e7eb; border-radius:18px; background:#fff; margin-bottom:18px; overflow:hidden; box-shadow:0 10px 30px rgba(15,23,42,.05); }
        .outlet-alert-head { display:flex; justify-content:space-between; align-items:flex-start; gap:18px; padding:18px 22px; cursor:pointer; }
        .outlet-alert-title { font-size:21px; font-weight:800; color:#0f172a; margin:0 0 8px; }
        .outlet-alert-meta { display:flex; flex-wrap:wrap; gap:8px; }
        .outlet-chip { display:inline-flex; align-items:center; padding:5px 10px; border-radius:999px; background:#f8fafc; color:#334155; font-size:12px; font-weight:700; border:1px solid #e2e8f0; }
        .risk-badge { min-width:120px; text-align:center; padding:10px 14px; border-radius:14px; font-weight:800; color:#fff; }
        .risk-high { background:linear-gradient(135deg, #b91c1c, #dc2626); }
        .risk-medium { background:linear-gradient(135deg, #b45309, #f59e0b); }
        .risk-low { background:linear-gradient(135deg, #0f766e, #14b8a6); }
        .outlet-alert-body { padding:0 22px 22px; border-top:1px solid #eef2f7; }
        .outlet-metrics { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; margin:18px 0; }
        .outlet-metric { background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; padding:14px 16px; }
        .outlet-metric .metric-label { display:block; color:#64748b; font-size:12px; font-weight:700; margin-bottom:6px; }
        .outlet-metric .metric-value { display:block; color:#0f172a; font-size:22px; font-weight:800; }
        .outlet-metric .metric-sub { display:block; color:#64748b; font-size:12px; margin-top:5px; }
        .alert-list { display:flex; flex-direction:column; gap:12px; }
        .alert-item { border:1px solid #e5e7eb; border-left-width:6px; border-radius:14px; padding:14px 16px; background:#fff; }
        .alert-item.high { border-left-color:#dc2626; background:#fff7f7; }
        .alert-item.medium { border-left-color:#f59e0b; background:#fffaf0; }
        .alert-item.low { border-left-color:#14b8a6; background:#f0fdfa; }
        .alert-item .severity { font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.05em; margin-bottom:6px; }
        .alert-item .title { font-size:16px; font-weight:800; color:#0f172a; margin-bottom:6px; }
        .alert-item .message { color:#475569; line-height:1.45; }
        .alert-meta-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:8px; margin-top:12px; }
        .alert-meta-cell { background:rgba(255,255,255,.7); border:1px solid #e5e7eb; border-radius:10px; padding:8px 10px; }
        .alert-meta-cell .meta-label { display:block; color:#64748b; font-size:11px; font-weight:700; margin-bottom:3px; text-transform:uppercase; }
        .alert-meta-cell .meta-value { display:block; color:#0f172a; font-size:13px; font-weight:700; word-break:break-word; }
        .empty-state { text-align:center; color:#64748b; padding:40px 20px; }
    </style>

    <div class="panel panel-default alert-warning-page">
        <div class="panel-heading">
            <h1 class="panel-title">Alert &amp; Warning Pengeluaran</h1>
        </div>
        <div class="panel-body">
            <div class="col-sm-12">
                <div class="alert-toolbar">
                    <div class="field">
                        <label style="display:block; margin-bottom:6px;">Outlet</label>
                        <select class="form-control" ng-model="model.outlet" ng-change="reload()">
                            <option ng-repeat="outlet in outletList" ng-value="outlet.id">{{outlet.outlet_name || outlet.name}}</option>
                        </select>
                    </div>
                    <div class="field">
                        <label style="display:block; margin-bottom:6px;">Bulan Analisa</label>
                        <p class="input-group">
                            <input
                                type="text"
                                class="form-control"
                                datepicker-popup="yyyy-MM"
                                ng-model="model.period"
                                is-open="datepicker.openedModel"
                                datepicker-options="dateOptions1"
                                close-text="Close"
                                current-text="Today"
                                clear-text="Clear"
                                ng-change="reload()">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default" ng-click="openModelStartDate($event)">
                                    <i class="glyphicon glyphicon-calendar"></i>
                                </button>
                            </span>
                        </p>
                    </div>
                    <div class="field">
                        <button class="btn btn-primary" ng-click="reload()" ng-disabled="loading">
                            {{ loading ? 'Menganalisa...' : 'Refresh Analisa' }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="col-sm-12" ng-if="result && result.success == 1">
                <div class="alert-summary-grid">
                    <div class="alert-card">
                        <span class="label">Outlet Dianalisa</span>
                        <span class="value">{{result.summary.outlets || 0}}</span>
                        <span class="hint">Bulan {{result.month}}</span>
                    </div>
                    <div class="alert-card">
                        <span class="label">High Alerts</span>
                        <span class="value" style="color:#b91c1c;">{{result.summary.high || 0}}</span>
                        <span class="hint">Perlu cek segera</span>
                    </div>
                    <div class="alert-card">
                        <span class="label">Medium Alerts</span>
                        <span class="value" style="color:#b45309;">{{result.summary.medium || 0}}</span>
                        <span class="hint">Perlu review</span>
                    </div>
                    <div class="alert-card">
                        <span class="label">Average Risk Score</span>
                        <span class="value">{{result.summary.average_risk_score | number:1}}</span>
                        <span class="hint">Skor rata-rata semua outlet</span>
                    </div>
                </div>
            </div>

            <div class="col-sm-12" ng-if="loading">
                <div class="empty-state">Sedang menganalisa pengeluaran outlet dan mencari pola anomali...</div>
            </div>

            <div class="col-sm-12" ng-if="!loading && result && result.success == 1 && (!result.outlets || result.outlets.length == 0)">
                <div class="empty-state">Belum ada data outlet yang bisa dianalisa pada periode ini.</div>
            </div>

            <div class="col-sm-12" ng-if="!loading && result && result.success == 1 && result.outlets.length > 0">
                <div class="outlet-alert-card" ng-repeat="outlet in result.outlets">
                    <div class="outlet-alert-head" ng-click="toggleOutlet(outlet.outlet_id)">
                        <div style="flex:1;">
                            <div class="outlet-alert-title">{{outlet.outlet_name}}</div>
                            <div class="outlet-alert-meta">
                                <span class="outlet-chip">High: {{outlet.severity_counts.high || 0}}</span>
                                <span class="outlet-chip">Medium: {{outlet.severity_counts.medium || 0}}</span>
                                <span class="outlet-chip">Low: {{outlet.severity_counts.low || 0}}</span>
                                <span class="outlet-chip">{{(outlet.alerts || []).length}} total alert</span>
                            </div>
                        </div>
                        <div class="risk-badge {{getRiskClass(outlet.risk_score)}}">
                            {{outlet.risk_label}}<br>
                            <span style="font-size:22px;">{{outlet.risk_score}}</span>
                        </div>
                    </div>

                    <div class="outlet-alert-body" ng-if="openedOutletId == outlet.outlet_id">
                        <div class="outlet-metrics">
                            <div class="outlet-metric">
                                <span class="metric-label">Gross Omzet</span>
                                <span class="metric-value">{{outlet.summary.gross_omzet | currency:"Rp."}}</span>
                            </div>
                            <div class="outlet-metric">
                                <span class="metric-label">Nett Omzet</span>
                                <span class="metric-value">{{outlet.summary.nett_omzet | currency:"Rp."}}</span>
                            </div>
                            <div class="outlet-metric">
                                <span class="metric-label">Total Expense</span>
                                <span class="metric-value">{{outlet.summary.expense_total | currency:"Rp."}}</span>
                                <span class="metric-sub">Avg 3 bulan: {{outlet.summary.historical_expense_avg | currency:"Rp."}}</span>
                            </div>
                            <div class="outlet-metric">
                                <span class="metric-label">Bahan Baku</span>
                                <span class="metric-value">{{outlet.summary.bahan_baku_total | currency:"Rp."}}</span>
                                <span class="metric-sub">{{outlet.summary.bahan_baku_pct | number:1}}% dari nett omzet</span>
                            </div>
                        </div>

                        <div class="alert-list" ng-if="outlet.alerts.length > 0">
                            <div class="alert-item {{alert.severity}}" ng-repeat="alert in outlet.alerts">
                                <div class="severity">{{alert.severity}}</div>
                                <div class="title">{{alert.title}}</div>
                                <div class="message">{{alert.message}}</div>
                                <div class="alert-meta-grid" ng-if="alert.meta">
                                    <div class="alert-meta-cell" ng-repeat="(key, value) in alert.meta">
                                        <span class="meta-label">{{key.split('_').join(' ')}}</span>
                                        <span class="meta-value" ng-if="value !== null && value !== undefined">{{value}}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="empty-state" ng-if="!outlet.alerts || outlet.alerts.length == 0">
                            Tidak ada alert besar pada outlet ini untuk bulan terpilih.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
