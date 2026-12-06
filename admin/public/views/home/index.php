<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/php/session_config.php'; ?>

<style>
    .home-welcome { margin: 0 0 18px; padding: 18px 20px; background: #eff6ff; border: 1px solid #bfdbfe; border-left: 4px solid #2563eb; border-radius: 8px; }
    .home-welcome h2 { margin: 0 0 8px; color: #172033; }
    .home-motivation { display: flex; align-items: center; gap: 10px; color: #1e3a5f; }
    .home-motivation .emoji { min-width: 86px; color: #2563eb; font-family: monospace; font-size: 15px; font-weight: 700; line-height: 1; }
    .home-motivation .caption { color: #64748b; font-size: 12px; font-weight: 700; margin-right: 4px; }
</style>

<div class="panel-default">
    <div class="panel-body">
        <div class="col-sm-12">
            <div class="home-welcome">
                <h2>Ganbatte Kudasaiii <?=htmlspecialchars($_SESSION['login']['name'] ?? '', ENT_QUOTES, 'UTF-8')?> (^-^)/</h2>
                <div class="home-motivation" role="status">
                    <span class="emoji" aria-hidden="true">{{dailyMotivation.emoji}}</span>
                    <span><span class="caption">Pesan hari ini:</span> {{dailyMotivation.text}}</span>
                </div>
            </div>
        </div>
        <hr/>
        <div class="col-xs-12 m-b-sm m-t-md" ng-if="outlet.is_bonus_enabled">
            <h4 class="bold">Omzet & Bonus Minggu Terakhir</h4>
            <div class="col-xs-12">
                <p>
                    <strong>{{beginWeekUTC}} - {{endWeekUTC}}</strong>
                </p>
                <button class="btn btn-default" ng-click="getPrevWeek()">Prev</button>
                <button class="btn btn-default" ng-click="getLatestWeek()">Minggu Ini</button>
                <button class="btn btn-default" ng-click="getNextWeek()">Next</button>

                <div class="col-xs-12 m-t-md">
                    <table class="table table-striped custom-table md-padding" style="width:600px">
                        <tbody>
                        <tr>
                            <td class="col-xs-3">OUTLET</td>
                            <td class="col-xs-3">TOTAL OMZET</td>
                            <td class="col-xs-3">BONUS PER KARYAWAN</td>
                        </tr>
                        <tr ng-repeat="item in weekly">
                            <td class="col-xs-3">{{item.NAME}}</td>
                            <td class="col-xs-3">{{item.TOTAL |currency:"Rp."}}</td>
                            <td class="col-xs-3">{{item.BONUS |currency:"Rp."}}</td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <hr/>
            <h4 class="bold">Target Bonus Mingguan</h4>
            <div class="col-xs-12">
                <table class="table table-striped custom-table md-padding" style="width:600px">
                    <tbody>
                    <tr>
                        <td class="col-xs-3">Target</td>
                        <td class="col-xs-3">Bonus per Minggu</td>
                    </tr>
                    <tr ng-repeat="item in bonus">
                        <td class="col-xs-3">{{item.target |currency:"Rp."}}</td>
                        <td class="col-xs-3">{{item.bonus |currency:"Rp."}}</td>
                    </tr>
                    </tbody>
                </table>
                * Catatan : <br/>
                - Omset bersih setelah dipotong fee platform ojol <br/>
                - Bonus hanya berlaku untuk karyawan yang telah bekerja lebih dari 3 bulan
            </div>
        </div>
        <hr/>
        <div class="col-xs-12 m-t-md">
            <h4 class="bold">Quick Links:</h4>
            <p>
            <?php
            if(($_SESSION['login']['role_id'] ?? '') == '1' ||  ($_SESSION['login']['role_id'] ?? '') == '2'
            ||  ($_SESSION['login']['role_id'] ?? '') == '4') {    //except NORMAL user
            ?>
                <a ui-sref="app.dashboard">Dashboard Harian/Mingguan</a>
            <?php
            }
            ?>
            <?php
            if(($_SESSION['login']['role_id'] ?? '') == '3') {
                ?>
                <a ui-sref="app.laporanharian">Laporan Harian</a>
            <?php
            }
            ?>
            </p>
            <p>
                <strong>DOKUMEN ATURAN DAN PANDUAN</strong>
                <ul>
                <li><span>Kewajiban Team Captain — dokumen operasional tidak disertakan</span></li>
                <li><span>Panduan dan Prosedur Kerja — dokumen operasional tidak disertakan</span></li>
                <li><span>Catatan Kios — dokumen operasional tidak disertakan</span></li>
                <li><span>Panduan Membuat dan Penyajian — dokumen operasional tidak disertakan</span></li>
                </ul>

                <!---->
                
                
            </p>
        </div>
    </div>
</div>
