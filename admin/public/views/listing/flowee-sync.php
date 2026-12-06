<div class="panel panel-default">
    <div class="panel-heading">
        <h1 class="panel-title">Flowee Sync</h1>
    </div>
    <div class="panel-body">
        <div class="alert alert-danger" ng-if="!loading && !isSuperAdmin()">
            Flowee Sync hanya bisa diakses Super Admin.
        </div>
        <div ng-if="loading" class="text-muted" style="padding:24px; text-align:center;">Memuat Flowee Sync...</div>
        <div ng-if="!loading && isSuperAdmin()">
            <div style="border:1px solid #e5e7eb; border-radius:8px; padding:14px; margin-bottom:16px;">
                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px;">
                    <div>
                        <label>Outlet</label>
                        <select class="form-control" ng-model="model.outlet" ng-options="x.id as x.name for x in outletList" ng-init="model.outlet = model.outlet || outletList[0].id" ng-change="refreshAll()"></select>
                    </div>
                    <div>
                        <label>Periode</label>
                        <p class="input-group">
                            <input type="text" class="form-control" datepicker-popup="yyyy-MM" ng-model="model.period" is-open="datepicker.opened" datepicker-options="{{dateOptions}}" close-text="Close" show-button-bar="false" datepicker-mode="'month'" ng-change="loadSyncStatus()">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default" ng-click="openMonth($event)">
                                    <i class="glyphicon glyphicon-calendar"></i>
                                </button>
                            </span>
                        </p>
                    </div>
                    <div>
                        <label>Versi Laporan</label>
                        <select class="form-control" ng-model="model.reportMode" ng-options="x.id as x.name for x in reportModeList" ng-change="loadSyncStatus()"></select>
                    </div>
                    <div>
                        <label>Jenis Data Flowee</label>
                        <select class="form-control" ng-model="model.floweeType" ng-options="x.id as x.name for x in floweeTypeList" ng-change="loadSyncStatus()"></select>
                    </div>
                </div>
            </div>

            <div style="border:1px solid #e5e7eb; border-radius:8px; padding:14px; margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; align-items:center; margin-bottom:12px;">
                    <div>
                        <strong>Konfigurasi Flowee Outlet</strong>
                        <span class="label" ng-class="flowee.config.has_api_key ? 'label-success' : 'label-default'" style="margin-left:6px;">
                            {{flowee.config.has_api_key ? 'Connected' : 'Belum connect'}}
                        </span>
                        <span class="text-muted" ng-if="flowee.config.api_key_masked" style="font-size:12px; margin-left:6px;">{{flowee.config.api_key_masked}}</span>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" ng-click="saveFloweeConfig()" ng-disabled="flowee.saving">
                        {{flowee.saving ? 'Menyimpan...' : 'Simpan Konfigurasi'}}
                    </button>
                </div>
                <div class="alert alert-danger" ng-if="flowee.error">{{flowee.error}}</div>
                <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px;">
                    <div>
                        <label>Flowee Base URL</label>
                        <input type="text" class="form-control input-sm" ng-model="flowee.config.api_base_url">
                    </div>
                    <div>
                        <label>API Key Outlet</label>
                        <div class="input-group">
                            <input type="password" class="form-control input-sm"
                                ng-model="flowee.config.api_key"
                                ng-disabled="!flowee.allowApiKeyEdit"
                                autocomplete="new-password"
                                name="flowee_api_key_manual"
                                data-lpignore="true"
                                placeholder="{{flowee.config.has_api_key ? 'Tersimpan aman, klik Ganti untuk mengubah' : 'Masukkan API key Flowee'}}">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default btn-sm" ng-click="flowee.allowApiKeyEdit = !flowee.allowApiKeyEdit">
                                    {{flowee.allowApiKeyEdit ? 'Batal' : 'Ganti'}}
                                </button>
                            </span>
                        </div>
                    </div>
                    <div>
                        <label>Default Account Cash Flow</label>
                        <input type="text" class="form-control input-sm" ng-model="flowee.config.petty_cash_account_code" placeholder="Fallback kategori kosong">
                    </div>
                    <div>
                        <label>Payment Source Cash Flow</label>
                        <input type="text" class="form-control input-sm" ng-model="flowee.config.petty_cash_payment_source">
                    </div>
                    <div>
                        <label>Category Source Cash Flow</label>
                        <input type="text" class="form-control input-sm" ng-model="flowee.config.petty_cash_category_source">
                    </div>
                    <div>
                        <label>Bank Account ID Closing</label>
                        <input type="number" class="form-control input-sm" ng-model="flowee.config.closing_bank_account_id" placeholder="Opsional">
                    </div>
                </div>
                <div style="margin-top:12px;">
                    <div style="display:flex; justify-content:space-between; gap:8px; align-items:center; flex-wrap:wrap;">
                        <div>
                            <strong>Account Flowee per Kategori Cash Flow</strong>
                            <div class="text-muted" style="font-size:12px;">Mapping ditentukan dan disimpan oleh sistem pengirim.</div>
                        </div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="btn btn-primary btn-sm" ng-click="saveFloweeConfig()" ng-disabled="flowee.saving">
                                {{flowee.saving ? 'Menyimpan...' : 'Simpan Mapping'}}
                            </button>
                        </div>
                    </div>
                    <div style="overflow-x:auto; max-height:240px; border:1px solid #e5e7eb; border-radius:8px; margin-top:8px;">
                        <table class="table table-striped custom-table" style="margin-bottom:0;">
                            <thead>
                                <tr>
                                    <th>Kategori</th>
                                    <th style="width:100px;">Tipe</th>
                                    <th style="width:280px;">Kode Account Flowee</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr ng-repeat="mapping in flowee.config.category_accounts">
                                    <td>{{mapping.category_name}}</td>
                                    <td><span class="label" ng-class="mapping.category_type == 'INCOME' ? 'label-success' : 'label-default'">{{mapping.category_type || '-'}}</span></td>
                                    <td><input type="text" class="form-control input-sm" ng-model="mapping.account_code" placeholder="{{flowee.config.petty_cash_account_code || '6000'}}"></td>
                                </tr>
                                <tr ng-if="!flowee.config.category_accounts.length">
                                    <td colspan="3" class="text-muted text-center" style="padding:12px;">Kategori cash flow belum dimuat.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div style="display:flex; justify-content:flex-end; margin-top:8px;">
                        <button type="button" class="btn btn-primary btn-sm" ng-click="saveFloweeConfig()" ng-disabled="flowee.saving">
                            {{flowee.saving ? 'Menyimpan...' : 'Simpan Mapping'}}
                        </button>
                    </div>
                </div>
            </div>

            <div style="border:1px solid #dbeafe; border-radius:8px; padding:14px; margin-bottom:16px; background:#f8fbff;">
                <div style="display:flex; justify-content:space-between; gap:12px; align-items:center; flex-wrap:wrap; margin-bottom:10px;">
                    <div>
                        <strong>Account Penjualan per Kanal</strong>
                        <div class="text-muted" style="font-size:12px;">Tarik akun dari Flowee, lalu pilih account yang sesuai untuk setiap kanal penjualan.</div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <button type="button" class="btn btn-info btn-sm" ng-click="matchFloweeChannelAccounts()" ng-disabled="flowee.channelMatching || !flowee.config.has_api_key">
                            {{flowee.channelMatching ? 'Menarik akun...' : 'Tarik Akun Flowee'}}
                        </button>
                        <button type="button" class="btn btn-primary btn-sm" ng-click="saveFloweeConfig()" ng-disabled="flowee.saving">Simpan Account Kanal</button>
                    </div>
                </div>
                <div style="overflow-x:auto; border:1px solid #e5e7eb; border-radius:8px;">
                    <table class="table table-striped custom-table" style="margin-bottom:0;">
                        <thead>
                            <tr><th>Kanal</th><th style="width:420px;">Account Flowee</th></tr>
                        </thead>
                        <tbody>
                            <tr ng-repeat="channel in flowee.config.channel_accounts">
                                <td>{{channel.channel_name}}</td>
                                <td>
                                    <select class="form-control input-sm"
                                        ng-model="channel.account_code"
                                        ng-options="option.code as (option.code + ' - ' + option.name) for option in channel.account_options">
                                        <option value="">Belum dipilih</option>
                                    </select>
                                    <div ng-if="channel.suggested_account_code" class="text-muted" style="font-size:11px; margin-top:4px;">
                                        Saran Flowee: {{channel.suggested_account_code}} - {{channel.suggested_account_name}}
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="border:1px solid #dbeafe; border-radius:8px; padding:14px; margin-bottom:16px; background:#f8fbff;">
                <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start; flex-wrap:wrap; margin-bottom:10px;">
                    <div>
                        <strong>Closing Summary / Rekon Flowee</strong>
                        <div class="text-muted" style="font-size:12px;">Mengirim ringkasan rekonsiliasi saldo akhir bulanan sesuai versi laporan yang dipilih.</div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <button type="button" class="btn btn-default btn-sm" ng-click="loadSyncStatus()" ng-disabled="closingSummary.loading || statusLoading">Refresh</button>
                        <button type="button" class="btn btn-primary btn-sm" ng-click="sendClosingSummary(false)" ng-disabled="closingSummary.sending">
                            {{closingSummary.sending ? 'Mengirim...' : 'Kirim Closing Summary'}}
                        </button>
                        <button type="button" class="btn btn-warning btn-sm" ng-click="sendClosingSummary(true)" ng-disabled="closingSummary.sending">
                            Resync Closing Summary
                        </button>
                    </div>
                </div>
                <div class="alert alert-danger" ng-if="closingSummary.error">{{closingSummary.error}}</div>
                <div class="text-muted" ng-if="closingSummary.loading" style="padding:12px; text-align:center;">Memuat closing summary...</div>
                <div ng-if="!closingSummary.loading && closingSummary.data">
                    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px; align-items:center;">
                        <span class="label" ng-class="{'label-success': closingSummary.data.sync_status == 'SUCCESS', 'label-danger': closingSummary.data.sync_status == 'FAILED', 'label-default': closingSummary.data.sync_status == 'NOT_SYNCED' || closingSummary.data.sync_status == 'PENDING'}">{{closingSummary.data.sync_status}}</span>
                        <span class="text-muted" style="font-size:12px;">{{closingSummary.data.external_id}}</span>
                        <span class="text-muted" style="font-size:12px;" ng-if="closingSummary.data.sent_at">Sent: {{closingSummary.data.sent_at}}</span>
                        <span class="text-muted" style="font-size:12px;" ng-if="closingSummary.data.response_code">Response: {{closingSummary.data.response_code}}</span>
                    </div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:10px;">
                        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px; background:#fff;">
                            <div class="text-muted">Saldo Akhir Mutasi</div>
                            <strong>{{closingSummary.data.payload.metrics.bank_ending_balance | currency:'Rp.'}}</strong>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px; background:#fff;">
                            <div class="text-muted">Saldo Kas Outlet</div>
                            <strong>{{closingSummary.data.payload.metrics.petty_cash_ending_balance | currency:'Rp.'}}</strong>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px; background:#fff;">
                            <div class="text-muted">Dana Belum Diterima</div>
                            <strong>{{closingSummary.data.payload.metrics.unreceived_revenue | currency:'Rp.'}}</strong>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px; background:#fff;">
                            <div class="text-muted">Inventory</div>
                            <strong>{{closingSummary.data.payload.metrics.inventory_ending_balance | currency:'Rp.'}}</strong>
                        </div>
                        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px; background:#fff;">
                            <div class="text-muted">Refund Pending</div>
                            <strong>{{closingSummary.data.payload.metrics.refund_pending | currency:'Rp.'}}</strong>
                        </div>
                        <div style="border:1px solid #fde68a; border-radius:8px; padding:10px; background:#fffbeb;">
                            <div class="text-muted">Selisih Cash Flow</div>
                            <strong ng-class="closingSummary.data.payload.metrics.cash_flow_difference < 0 ? 'text-danger' : 'text-success'">{{closingSummary.data.payload.metrics.cash_flow_difference | currency:'Rp.'}}</strong>
                        </div>
                    </div>
                    <div class="text-muted" style="font-size:12px; margin-top:8px;">
                        Payload dikirim ke <code>/api/external/v1/closing-summary</code>. Jika Bank Account ID Closing diisi pada konfigurasi, field tersebut ikut dikirim.
                    </div>
                </div>
            </div>

            <div class="alert" ng-if="flowee.lastResult" ng-class="flowee.lastResult.success ? 'alert-success' : 'alert-danger'">
                {{flowee.lastResult.message}}
                <span ng-if="flowee.lastResult.amount">Total: {{flowee.lastResult.amount | currency:'Rp.'}}</span>
            </div>

            <div ng-if="syncProgress.total" style="border:1px solid #dbeafe; border-radius:8px; padding:12px; margin-bottom:16px; background:#eff6ff;">
                <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; align-items:center; margin-bottom:8px;">
                    <strong>{{model.floweeType == 'revenue' ? 'Progress Sync Pendapatan' : 'Progress Sync Cash Flow'}}</strong>
                    <span>{{syncProgress.done}} / {{syncProgress.total}} baris ({{syncProgress.percent || 0}}%)</span>
                </div>
                <div class="progress" style="height:18px; margin-bottom:8px;">
                    <div class="progress-bar progress-bar-info" role="progressbar" aria-valuenow="{{syncProgress.percent || 0}}" aria-valuemin="0" aria-valuemax="100" ng-style="{'width': (syncProgress.percent || 0) + '%'}">
                        {{syncProgress.percent || 0}}%
                    </div>
                </div>
                <div style="display:flex; gap:14px; flex-wrap:wrap; font-size:12px;">
                    <span>{{syncProgress.message}}</span>
                    <span class="text-success">Sukses: {{syncProgress.success || 0}}</span>
                    <span>Skipped: {{syncProgress.skipped || 0}}</span>
                    <span class="text-danger">Gagal: {{syncProgress.failed || 0}}</span>
                </div>
                <div class="text-muted" ng-if="syncProgress.current" style="font-size:12px; margin-top:4px;">
                    {{syncProgress.current.external_id}} - {{syncProgress.current.description}}
                </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:12px; margin-bottom:16px;">
                <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px;">
                    <div class="text-muted">Total</div>
                    <strong>{{summary.total_rows || 0}}</strong>
                </div>
                <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px;">
                    <div class="text-muted">Sukses</div>
                    <strong class="text-success">{{summary.success || 0}}</strong>
                </div>
                <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px;">
                    <div class="text-muted">Gagal</div>
                    <strong class="text-danger">{{summary.failed || 0}}</strong>
                </div>
                <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px;">
                    <div class="text-muted">Belum Sync</div>
                    <strong>{{summary.pending || 0}}</strong>
                </div>
                <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px;">
                    <div class="text-muted">Missing Account</div>
                    <strong class="text-warning">{{summary.missing_account || 0}}</strong>
                </div>
                <div style="border:1px solid #e5e7eb; border-radius:8px; padding:12px;">
                    <div class="text-muted">Total Amount</div>
                    <strong>{{summary.total_amount | currency:'Rp.'}}</strong>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:12px;">
                <button type="button" class="btn btn-default" ng-click="loadSyncStatus()" ng-disabled="statusLoading">Refresh Status</button>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" class="btn btn-info" ng-click="sendFlowee(false, true)" ng-disabled="sending || !flowee.config.has_api_key || !selectedFloweeCount()">
                        Sync Terpilih ({{selectedFloweeCount() || 0}})
                    </button>
                    <button type="button" class="btn btn-warning" ng-click="sendFlowee(true, true)" ng-disabled="sending || !flowee.config.has_api_key || !selectedFloweeCount()">
                        Resync Terpilih
                    </button>
                    <button type="button" class="btn btn-danger" ng-click="deleteSelectedFlowee()" ng-disabled="sending || !flowee.config.has_api_key || !selectedFloweeCount()">
                        Delete Flowee Terpilih
                    </button>
                    <button type="button" class="btn btn-primary" ng-click="sendFlowee(false, false)" ng-disabled="sending || !flowee.config.has_api_key">
                        {{sending ? 'Memproses...' : 'Sync Belum Sukses'}}
                    </button>
                    <button type="button" class="btn btn-warning" ng-click="sendFlowee(true, false)" ng-disabled="sending || !flowee.config.has_api_key">
                        Resync Semua
                    </button>
                </div>
            </div>
            <div class="text-muted" style="font-size:12px; margin-bottom:10px;">
                Mode Pendapatan mengirim penjualan kategori income per kanal. Mode Expense Saja hanya mengirim transaksi pengeluaran. Mode Cash Flow mengirim income dan expense sekaligus. Jika tanpa account match tetap dikirim, transaksi masuk Flowee sebagai pending dan belum posted ke ledger.
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                <div style="max-width:260px; width:100%;">
                    <label>Filter Status</label>
                    <select class="form-control input-sm" ng-model="model.syncStatusFilter" ng-options="x.id as x.name for x in syncStatusFilterList"></select>
                </div>
                <div class="text-muted" style="font-size:12px;">
                    Menampilkan {{filteredFloweeRecords.length || 0}} dari {{records.length || 0}} baris
                </div>
                <button type="button" class="btn btn-default btn-sm" ng-click="toggleFilteredFloweeSelection()" ng-disabled="!filteredFloweeRecords.length">
                    Pilih/Batal Semua Filter
                </button>
            </div>

            <div class="text-muted" ng-if="statusLoading" style="padding:24px; text-align:center;">Memuat status sync...</div>
            <div style="overflow-x:auto;" ng-if="!statusLoading">
                <table class="table table-striped table-bordered custom-table" style="min-width:1100px;">
                    <thead>
                        <tr>
                            <th style="width:38px;"></th>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>Keterangan</th>
                            <th>Kategori</th>
                            <th>Tipe</th>
                            <th>External ID</th>
                            <th>Account</th>
                            <th class="text-right">Amount</th>
                            <th>Status</th>
                            <th>Response</th>
                            <th>Sent At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr ng-repeat="row in filteredFloweeRecords = (records | filter:floweeStatusFilter)">
                            <td><input type="checkbox" ng-model="row.selected"></td>
                            <td>{{$index + 1}}</td>
                            <td>{{row.cash_date | date:'dd MMM yyyy'}}</td>
                            <td>{{row.description}}</td>
                            <td>{{row.category_name || '-'}}</td>
                            <td><span class="label" ng-class="row.transaction_type == 'CREDIT' ? 'label-success' : 'label-default'">{{row.transaction_type}}</span></td>
                            <td>{{row.external_id}}</td>
                            <td>
                                <span ng-if="row.account_code">{{row.account_code}}</span>
                                <span ng-if="!row.account_code" class="label label-warning">Belum diset</span>
                            </td>
                            <td class="text-right">{{row.amount | currency:'Rp.'}}</td>
                            <td>
                                <span class="label" ng-class="{'label-success': row.sync_status == 'SUCCESS', 'label-danger': row.sync_status == 'FAILED', 'label-warning': row.sync_status == 'DELETED' || row.sync_status == 'NEED_RESYNC', 'label-default': row.sync_status == 'NOT_SYNCED' || row.sync_status == 'PENDING'}">{{row.sync_status}}</span>
                            </td>
                            <td>{{row.response_code || '-'}} <span ng-if="row.message">- {{row.message}}</span></td>
                            <td>{{row.sent_at || '-'}}</td>
                        </tr>
                        <tr ng-if="!filteredFloweeRecords.length">
                            <td colspan="12" class="text-center text-muted" style="padding:24px;">Tidak ada data untuk filter ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
