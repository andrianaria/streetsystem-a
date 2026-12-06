angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('DashboardController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {

            $scope.model = {
                outlet: null,
                dateStart: new Date(),
                dateEnd: new Date(),
            };

            $scope.outletList = [];
            $scope.rows = [];
            $scope.totals = { gross_omzet: 0, pb1: 0, service_charge: 0, fee: 0, nett_omzet: 0 };
            $scope.prevTotals = { gross_omzet: 0, pb1: 0, service_charge: 0, fee: 0, nett_omzet: 0 };
            $scope.averages = { gross_per_day: 0, nett_per_day: 0 };
            $scope.delta = { gross: null, nett: null };
            $scope.projection = null;
            $scope.activeTab = 'ringkasan';
            $scope.trend = { loading: false, monthly: [], weekly: [], monthOptions: [], selectedMonth: null };
            $scope.analysis = {
                loading: false,
                targetPct: 30,
                summary: {},
                topItems: [],
                allItems: [],
                recommendations: []
            };
            $scope.simulator = {
                globalPct: 0,
                summary: {
                    current_gross_omzet: 0,
                    current_nett_omzet: 0,
                    current_bahan_baku_pct: 0,
                    simulated_gross_omzet: 0,
                    simulated_nett_omzet: 0,
                    simulated_bahan_baku_pct: 0,
                    omzet_delta: 0,
                    nett_delta: 0
                },
                items: []
            };
            $scope.extremes = {
                high_day: null,
                low_day: null,
                high_week: null,
                low_week: null,
            };
            $scope.datepicker = { openedStart: false, openedEnd: false };

            activate();

            function activate() {
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                        return;
                    }

                    // Default range: first day of this month -> today
                    var now = new Date();
                    $scope.model.dateEnd = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                    $scope.model.dateStart = new Date(now.getFullYear(), now.getMonth(), 1);

                    // Load outlet list (same logic as other pages)
                    $http.get('php/get_outlet.php').success(function(data){
                        var outlets = data.records || [];
                        $scope.outletList = [];
                        if($scope.user.role_id == '1' || $scope.user.role_id == '4') {
                            // Add ALL option
                            $scope.outletList.push({id: 'all', outlet_name: 'SEMUA OUTLET'});
                            $scope.outletList = $scope.outletList.concat(outlets);
                        } else {
                            var res = ($scope.user.outlet_id || '').split(",");
                            angular.forEach(res, function(outlet) {
                                angular.forEach(outlets, function (row) {
                                    if (String(row.id) === String(outlet)) {
                                        $scope.outletList.push(row);
                                    }
                                })
                            })
                        }
                        if($scope.outletList.length > 0) {
                            $scope.model.outlet = $scope.outletList[0].id;
                        }
                        $scope.reload();
                    });
                });

            }

            $scope.openStart = function($event){
                $event.preventDefault(); $event.stopPropagation();
                $timeout(function(){ $scope.datepicker.openedStart = true; }, 50);
            };
            $scope.openEnd = function($event){
                $event.preventDefault(); $event.stopPropagation();
                $timeout(function(){ $scope.datepicker.openedEnd = true; }, 50);
            };

            $scope.applyPreset = function(preset) {
                var today = new Date();
                // normalize "today" to local date (00:00) to avoid timezone drift in datepicker
                var t = new Date(today.getFullYear(), today.getMonth(), today.getDate());

                function startOfWeek(d) {
                    var day = d.getDay(); // 0=Sun..6=Sat
                    var diffToMon = (day === 0) ? -6 : (1 - day);
                    var s = new Date(d);
                    s.setDate(d.getDate() + diffToMon);
                    return new Date(s.getFullYear(), s.getMonth(), s.getDate());
                }

                function endOfWeek(d) {
                    var s = startOfWeek(d);
                    var e = new Date(s);
                    e.setDate(s.getDate() + 6);
                    return new Date(e.getFullYear(), e.getMonth(), e.getDate());
                }

                if (preset === 'this_week') {
                    $scope.model.dateStart = startOfWeek(t);
                    $scope.model.dateEnd = t;
                } else if (preset === 'last_week') {
                    var lastWeekEnd = new Date(startOfWeek(t));
                    lastWeekEnd.setDate(lastWeekEnd.getDate() - 1);
                    $scope.model.dateStart = startOfWeek(lastWeekEnd);
                    $scope.model.dateEnd = endOfWeek(lastWeekEnd);
                } else if (preset === 'this_month') {
                    $scope.model.dateStart = new Date(t.getFullYear(), t.getMonth(), 1);
                    $scope.model.dateEnd = t;
                } else if (preset === 'last_month') {
                    var lastMonthStart = new Date(t.getFullYear(), t.getMonth() - 1, 1);
                    var lastMonthEnd = new Date(t.getFullYear(), t.getMonth(), 0); // last day prev month
                    $scope.model.dateStart = lastMonthStart;
                    $scope.model.dateEnd = lastMonthEnd;
                } else if (preset === 'this_year') {
                    $scope.model.dateStart = new Date(t.getFullYear(), 0, 1);
                    $scope.model.dateEnd = t;
                } else if (preset === 'last_year') {
                    $scope.model.dateStart = new Date(t.getFullYear() - 1, 0, 1);
                    $scope.model.dateEnd = new Date(t.getFullYear() - 1, 11, 31);
                }

                $scope.reload();
            };

            $scope.setTab = function(tab) {
                $scope.activeTab = tab;
                if (tab === 'tren') {
                    $timeout(function(){ $scope.loadTrends(); }, 50);
                } else if (tab === 'analisa') {
                    $timeout(function(){ $scope.loadAnalysis(); }, 50);
                } else if (tab === 'simulator') {
                    $timeout(function(){ $scope.loadAnalysis(); }, 50);
                }
            };

            $scope.reload = function() {
                if(!$scope.model.dateStart || !$scope.model.dateEnd) return;
                var dateStart = formatDateYMD($scope.model.dateStart);
                var dateEnd = formatDateYMD($scope.model.dateEnd);

                var access = "all";
                if($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                    access = $scope.user.outlet_id;
                } else {
                    // admin can choose outlet or all
                    if($scope.model.outlet && $scope.model.outlet !== 'all') access = String($scope.model.outlet);
                }

                var url = "php/get_reportdata.php?f=getSalesDashboard&dateStart="+encodeURIComponent(dateStart)+"&dateEnd="+encodeURIComponent(dateEnd)+"&access="+encodeURIComponent(access);
                $http.get(url).success(function(data){
                    if(data && data.success == 1) {
                        var rawRows = data.records || [];
                        // Fill missing days with zeros so chart/table are continuous.
                        var byDate = {};
                        rawRows.forEach(function(r){
                            byDate[r.cash_date] = r;
                        });

                        var filled = [];
                        var cur = new Date(dateStart + "T00:00:00");
                        var effectiveEnd = (data && data.effective_end) ? data.effective_end : dateEnd;
                        var end = new Date(effectiveEnd + "T00:00:00");
                        while (cur.getTime() <= end.getTime()) {
                            var y = cur.getFullYear();
                            var m = ("0" + (cur.getMonth()+1)).slice(-2);
                            var d = ("0" + cur.getDate()).slice(-2);
                            var key = y + "-" + m + "-" + d;
                            var r0 = byDate[key] || { cash_date: key, gross_omzet: 0, pb1: 0, service_charge: 0, fee: 0, nett_omzet: 0 };
                            var dayName = indoDayName(cur.getDay());
                            var dateLabel = indoDateLabel(cur);
                            filled.push({
                                cash_date: r0.cash_date,
                                gross_omzet: Number(r0.gross_omzet || 0),
                                pb1: Number(r0.pb1 || 0),
                                service_charge: Number(r0.service_charge || 0),
                                fee: Number(r0.fee || 0),
                                nett_omzet: Number(r0.nett_omzet || 0),
                                day_name: dayName,
                                date_label: dateLabel, // "Senin, 4 Mei"
                            });
                            cur.setDate(cur.getDate() + 1);
                        }

                        $scope.rows = filled;
                        $scope.totals = data.totals || $scope.totals;
                        $scope.prevTotals = data.prev_totals || $scope.prevTotals;
                        $scope.projection = data.projection || null;
                        var days = filled.length || 1;
                        $scope.averages = {
                            gross_per_day: Number($scope.totals.gross_omzet || 0) / days,
                            nett_per_day: Number($scope.totals.nett_omzet || 0) / days,
                        };
                        $scope.delta = {
                            gross: computeDelta(Number($scope.totals.gross_omzet || 0), Number($scope.prevTotals.gross_omzet || 0)),
                            nett: computeDelta(Number($scope.totals.nett_omzet || 0), Number($scope.prevTotals.nett_omzet || 0)),
                        };
                        computeExtremes();
                        $timeout(function(){ drawChart(); }, 50);

                        // If trend tab is active, refresh its data too (based on current filter/outlet)
                        if ($scope.activeTab === 'tren') {
                            $timeout(function(){ $scope.loadTrends(); }, 50);
                        } else if ($scope.activeTab === 'analisa') {
                            $timeout(function(){ $scope.loadAnalysis(); }, 50);
                        } else if ($scope.activeTab === 'simulator') {
                            $timeout(function(){ $scope.loadAnalysis(); }, 50);
                        }
                    }
                });
            };

            $scope.loadTrends = function() {
                if(!$scope.model.dateEnd) return;
                $scope.trend.loading = true;

                var access = "all";
                if($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                    access = $scope.user.outlet_id;
                } else {
                    if($scope.model.outlet && $scope.model.outlet !== 'all') access = String($scope.model.outlet);
                }

                var anchorDate = formatDateYMD($scope.model.dateEnd);
                var url = "php/get_reportdata.php?f=getSalesDashboardTrends&anchorDate="+encodeURIComponent(anchorDate)+"&access="+encodeURIComponent(access);
                $http.get(url).success(function(data){
                    $scope.trend.loading = false;
                    if(!data || data.success != 1) return;

                    $scope.trend.monthly = data.monthly || [];
                    $scope.trend.weekly = data.weekly || [];

                    $scope.trend.monthOptions = ($scope.trend.monthly || []).map(function(m){
                        return { ym: m.ym, label: formatIndoMonthLabel(m.ym) };
                    });
                    $scope.trend.selectedMonth = data.month || (($scope.trend.monthOptions[$scope.trend.monthOptions.length-1] || {}).ym);

                    $timeout(function(){
                        drawMonthChart();
                        drawWeekChart();
                    }, 50);
                });
            };

            $scope.loadWeeklyTrend = function() {
                if(!$scope.model.dateEnd || !$scope.trend.selectedMonth) return;

                var access = "all";
                if($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                    access = $scope.user.outlet_id;
                } else {
                    if($scope.model.outlet && $scope.model.outlet !== 'all') access = String($scope.model.outlet);
                }

                var anchorDate = formatDateYMD($scope.model.dateEnd);
                var url = "php/get_reportdata.php?f=getSalesDashboardTrends&anchorDate="+encodeURIComponent(anchorDate)+"&month="+encodeURIComponent($scope.trend.selectedMonth)+"&access="+encodeURIComponent(access);
                $http.get(url).success(function(data){
                    if(!data || data.success != 1) return;
                    $scope.trend.weekly = data.weekly || [];
                    $timeout(function(){ drawWeekChart(); }, 50);
                });
            };

            $scope.loadAnalysis = function() {
                if(!$scope.model.dateStart || !$scope.model.dateEnd) return;
                $scope.analysis.loading = true;

                var dateStart = formatDateYMD($scope.model.dateStart);
                var dateEnd = formatDateYMD($scope.model.dateEnd);
                var access = "all";
                if($scope.user.role_id != '1' && $scope.user.role_id != '4') {
                    access = $scope.user.outlet_id;
                } else if($scope.model.outlet && $scope.model.outlet !== 'all') {
                    access = String($scope.model.outlet);
                }

                var url = "php/get_reportdata.php?f=getSalesDashboardAnalysis"
                    + "&dateStart=" + encodeURIComponent(dateStart)
                    + "&dateEnd=" + encodeURIComponent(dateEnd)
                    + "&access=" + encodeURIComponent(access)
                    + "&targetPct=" + encodeURIComponent($scope.analysis.targetPct || 30);

                $http.get(url).success(function(data){
                    $scope.analysis.loading = false;
                    if(!data || data.success != 1) return;
                    $scope.analysis.summary = data.summary || {};
                    $scope.analysis.topItems = data.top_items || [];
                    $scope.analysis.allItems = data.all_items || [];
                    $scope.analysis.recommendations = data.recommendations || [];
                    hydrateSimulator();
                }).error(function(){
                    $scope.analysis.loading = false;
                });
            };

            function hydrateSimulator() {
                var items = angular.copy($scope.analysis.allItems || []);
                $scope.simulator.items = items.map(function(item){
                    var currentPrice = Number(item.current_price || 0);
                    var qtySold = Number(item.qty_sold || 0);
                    return angular.extend({}, item, {
                        increase_pct: Number($scope.simulator.globalPct || 0),
                        simulated_price: currentPrice,
                        simulated_sales: currentPrice * qtySold,
                        sales_delta: 0
                    });
                });
                recalcSimulator();
            }

            function roundToNearestHundred(value) {
                return Math.round(Number(value || 0) / 100) * 100;
            }

            $scope.applyGlobalIncrease = function() {
                angular.forEach($scope.simulator.items, function(item){
                    item.increase_pct = Number($scope.simulator.globalPct || 0);
                });
                recalcSimulator();
            };

            $scope.recalcSimulator = function() {
                recalcSimulator();
            };

            function recalcSimulator() {
                var summary = $scope.analysis.summary || {};
                var currentGross = Number(summary.gross_omzet || 0);
                var currentNett = Number(summary.nett_omzet || 0);
                var bahanBaku = Number(summary.bahan_baku_total || 0);
                var pb1Rate = currentGross > 0 ? (Number(summary.pb1 || 0) / currentGross) : 0;
                var scRate = currentGross > 0 ? (Number(summary.service_charge || 0) / currentGross) : 0;
                var feeRate = currentGross > 0 ? (Number(summary.fee || 0) / currentGross) : 0;

                var simulatedSalesTotal = 0;
                var currentSalesTotal = 0;

                angular.forEach($scope.simulator.items, function(item){
                    var qtySold = Number(item.qty_sold || 0);
                    var currentPrice = Number(item.current_price || 0);
                    var pct = Number(item.increase_pct || 0);
                    var simulatedPrice = currentPrice * (1 + (pct / 100));
                    simulatedPrice = roundToNearestHundred(simulatedPrice);
                    if (simulatedPrice < 0) simulatedPrice = 0;

                    item.simulated_price = simulatedPrice;
                    item.simulated_sales = simulatedPrice * qtySold;
                    item.sales_delta = item.simulated_sales - (currentPrice * qtySold);

                    simulatedSalesTotal += Number(item.simulated_sales || 0);
                    currentSalesTotal += (currentPrice * qtySold);
                });

                var omzetDelta = simulatedSalesTotal - currentSalesTotal;
                var simulatedGross = currentGross + omzetDelta;
                var simulatedPb1 = simulatedGross * pb1Rate;
                var simulatedSc = simulatedGross * scRate;
                var simulatedFee = simulatedGross * feeRate;
                var simulatedNett = simulatedGross - simulatedPb1 - simulatedSc - simulatedFee;

                $scope.simulator.summary = {
                    current_gross_omzet: currentGross,
                    current_nett_omzet: currentNett,
                    current_bahan_baku_pct: currentNett > 0 ? ((bahanBaku / currentNett) * 100) : 0,
                    simulated_gross_omzet: simulatedGross,
                    simulated_nett_omzet: simulatedNett,
                    simulated_bahan_baku_pct: simulatedNett > 0 ? ((bahanBaku / simulatedNett) * 100) : 0,
                    omzet_delta: omzetDelta,
                    nett_delta: simulatedNett - currentNett
                };
            }

            function computeDelta(cur, prev) {
                var p = Number(prev || 0);
                var c = Number(cur || 0);
                var diff = c - p;
                var pct = null;
                if (p === 0) {
                    pct = (c === 0) ? 0 : 100;
                } else {
                    pct = (diff / Math.abs(p)) * 100;
                }
                var dir = (diff > 0) ? 'up' : ((diff < 0) ? 'down' : 'flat');
                return { cur: c, prev: p, diff: diff, pct: pct, dir: dir };
            }

            $scope.deltaIcon = function(dir) {
                if (dir === 'up') return '▲';
                if (dir === 'down') return '▼';
                return '•';
            };

            $scope.deltaClass = function(dir) {
                if (dir === 'up') return 'text-success';
                if (dir === 'down') return 'text-danger';
                return 'text-muted';
            };

            $scope.formatPct = function(pct) {
                if (pct === null || pct === undefined) return '-';
                var n = Number(pct);
                if (isNaN(n)) return '-';
                return n.toFixed(1) + '%';
            };

            function computeExtremes() {
                var rows = $scope.rows || [];
                if (rows.length === 0) {
                    $scope.extremes = { high_day:null, low_day:null, high_week:null, low_week:null };
                    return;
                }

                // Daily extremes based on gross omzet
                var highDay = null, lowDay = null;
                rows.forEach(function(r){
                    var v = Number(r.gross_omzet || 0);
                    if (!highDay || v > highDay.amount) highDay = { label: r.date_label || r.cash_date, amount: v };
                    if (!lowDay || v < lowDay.amount) lowDay = { label: r.date_label || r.cash_date, amount: v };
                });

                // Weekly (Mon-Sun) aggregates based on gross omzet
                var weekMap = {}; // weekKey -> {start, end, amount}
                rows.forEach(function(r){
                    var dt = new Date(r.cash_date + "T00:00:00");
                    // Monday as start (0..6 where 0=Sun)
                    var day = dt.getDay();
                    var diffToMon = (day === 0) ? -6 : (1 - day);
                    var start = new Date(dt);
                    start.setDate(dt.getDate() + diffToMon);
                    var end = new Date(start);
                    end.setDate(start.getDate() + 6);
                    var key = start.toISOString().slice(0,10);
                    if (!weekMap[key]) {
                        weekMap[key] = { start: start, end: end, amount: 0 };
                    }
                    weekMap[key].amount += Number(r.gross_omzet || 0);
                });

                var highWeek = null, lowWeek = null;
                Object.keys(weekMap).forEach(function(k){
                    var w = weekMap[k];
                    var label = indoRangeLabel(w.start, w.end); // "4 Mei s/d 10 Mei"
                    if (!highWeek || w.amount > highWeek.amount) highWeek = { label: label, amount: w.amount };
                    if (!lowWeek || w.amount < lowWeek.amount) lowWeek = { label: label, amount: w.amount };
                });

                $scope.extremes = {
                    high_day: highDay,
                    low_day: lowDay,
                    high_week: highWeek,
                    low_week: lowWeek,
                };
            }

            function indoDayName(dayIndex) {
                // JS getDay(): 0=Sun..6=Sat
                var names = ["Minggu","Senin","Selasa","Rabu","Kamis","Jumat","Sabtu"];
                return names[dayIndex] || "";
            }

            function indoMonthName(monthIndex) {
                var months = ["Januari","Februari","Maret","April","Mei","Juni","Juli","Agustus","September","Oktober","November","Desember"];
                return months[monthIndex] || "";
            }

            function indoDateLabel(dateObj) {
                var d = dateObj.getDate();
                var m = indoMonthName(dateObj.getMonth());
                var day = indoDayName(dateObj.getDay());
                return day + ", " + d + " " + m;
            }

            function indoRangeLabel(startDateObj, endDateObj) {
                var s = startDateObj.getDate() + " " + indoMonthName(startDateObj.getMonth());
                var e = endDateObj.getDate() + " " + indoMonthName(endDateObj.getMonth());
                return s + " s/d " + e;
            }

            function formatIndoMonthLabel(ym) {
                if (!ym) return '';
                var parts = String(ym).split('-');
                if (parts.length < 2) return ym;
                var y = parts[0];
                var m = parseInt(parts[1], 10) - 1;
                return indoMonthName(m) + ' ' + y;
            }

            function parseYMD(ymd) {
                if (!ymd) return null;
                var parts = String(ymd).split('-');
                if (parts.length < 3) return null;
                var y = parseInt(parts[0], 10);
                var m = parseInt(parts[1], 10) - 1;
                var d = parseInt(parts[2], 10);
                if (isNaN(y) || isNaN(m) || isNaN(d)) return null;
                return new Date(y, m, d);
            }

            function formatIndoWeekLabel(minDate, maxDate) {
                var s = parseYMD(minDate);
                var e = parseYMD(maxDate);
                if (!s || !e) return (minDate || '') + ' s/d ' + (maxDate || '');
                return s.getDate() + ' ' + indoMonthName(s.getMonth()) + ' s/d ' + e.getDate() + ' ' + indoMonthName(e.getMonth());
            }

            function rupiahCompactTick(v) {
                var n = Number(v || 0);
                if (Math.abs(n) >= 1000000000) return "Rp." + (n/1000000000).toFixed(1) + "M";
                if (Math.abs(n) >= 1000000) return "Rp." + (n/1000000).toFixed(1) + "Jt";
                if (Math.abs(n) >= 1000) return "Rp." + (n/1000).toFixed(0) + "Rb";
                return "Rp." + n.toFixed(0);
            }

            function rupiahFull(v) {
                var n = Number(v || 0);
                try {
                    return "Rp." + n.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
                } catch (e) {
                    return "Rp." + n.toFixed(0);
                }
            }

            function ensureTooltip() {
                if ($("#flotTooltip").length) return;
                $("<div id='flotTooltip'></div>").css({
                    position: "absolute",
                    display: "none",
                    border: "1px solid #e5e7eb",
                    padding: "8px 10px",
                    "background-color": "#ffffff",
                    "border-radius": "8px",
                    "box-shadow": "0 10px 25px rgba(0,0,0,0.08)",
                    "font-size": "12px",
                    color: "#111827",
                    "z-index": 9999
                }).appendTo("body");
            }

            function showTooltip(pageX, pageY, html) {
                ensureTooltip();
                $("#flotTooltip").html(html).css({ top: pageY + 10, left: pageX + 12 }).fadeIn(120);
            }

            function hideTooltip() {
                $("#flotTooltip").hide();
            }

            function bindHoverTooltip(containerSelector, xLabelFn) {
                if (!window.$) return;
                var el = $(containerSelector);
                if (!el.length) return;
                el.off("plothover");
                el.on("plothover", function (event, pos, item) {
                    if (!item) { hideTooltip(); return; }
                    var x = item.datapoint[0];
                    var y = item.datapoint[1];
                    var series = (item.series && item.series.label) ? item.series.label : '';
                    var xLabel = xLabelFn ? xLabelFn(x, item) : '';
                    var html = "<div style='font-weight:700; margin-bottom:4px;'>" + series + "</div>"
                             + (xLabel ? "<div style='color:#6b7280; margin-bottom:4px;'>" + xLabel + "</div>" : "")
                             + "<div style='font-size:14px; font-weight:800;'>" + rupiahFull(y) + "</div>";
                    showTooltip(item.pageX, item.pageY, html);
                });
            }

            function drawMonthChart() {
                if(!window.$ || !$.plot) return;
                var gross = [];
                var nett = [];
                var ticks = [];
                ($scope.trend.monthly || []).forEach(function(m, idx){
                    gross.push([idx, Number(m.gross_omzet || 0)]);
                    nett.push([idx, Number(m.nett_omzet || 0)]);
                    ticks.push([idx, formatIndoMonthLabel(m.ym)]);
                });
                $.plot($("#salesMonthChart"), [
                    { label: "Omzet Kotor", data: gross, color: "#2563eb", lines: { show:true, lineWidth:2 }, points:{ show:true, radius:2 } },
                    { label: "Omzet Bersih", data: nett, color: "#16a34a", lines: { show:true, lineWidth:2 }, points:{ show:true, radius:2 } },
                ], {
                    xaxis: { ticks: ticks, tickLength: 0 },
                    yaxis: { tickFormatter: rupiahCompactTick },
                    grid: { borderWidth:1, borderColor:"#e5e7eb", hoverable:true, clickable:false },
                    legend: { position: "ne", backgroundOpacity: 0 }
                });

                bindHoverTooltip("#salesMonthChart", function(x){
                    var idx = Math.round(Number(x));
                    var row = ($scope.trend.monthly || [])[idx];
                    if (!row) return "";
                    return formatIndoMonthLabel(row.ym);
                });
            }

            function drawWeekChart() {
                if(!window.$ || !$.plot) return;
                var gross = [];
                var nett = [];
                var ticks = [];
                ($scope.trend.weekly || []).forEach(function(w, idx){
                    gross.push([idx, Number(w.gross_omzet || 0)]);
                    nett.push([idx, Number(w.nett_omzet || 0)]);
                    ticks.push([idx, formatIndoWeekLabel(w.min_date, w.max_date)]);
                });
                $.plot($("#salesWeekChart"), [
                    { label: "Omzet Kotor", data: gross, color: "#2563eb", lines: { show:true, lineWidth:2 }, points:{ show:true, radius:2 } },
                    { label: "Omzet Bersih", data: nett, color: "#16a34a", lines: { show:true, lineWidth:2 }, points:{ show:true, radius:2 } },
                ], {
                    xaxis: { ticks: ticks, tickLength: 0 },
                    yaxis: { tickFormatter: rupiahCompactTick },
                    grid: { borderWidth:1, borderColor:"#e5e7eb", hoverable:true, clickable:false },
                    legend: { position: "ne", backgroundOpacity: 0 }
                });

                bindHoverTooltip("#salesWeekChart", function(x){
                    var idx = Math.round(Number(x));
                    var row = ($scope.trend.weekly || [])[idx];
                    if (!row) return "";
                    return formatIndoWeekLabel(row.min_date, row.max_date);
                });
            }

            function drawChart() {
                if(!window.$ || !$.plot) return;
                var gross = [];
                var nett = [];
                ($scope.rows || []).forEach(function(r){
                    var d = new Date(r.cash_date).getTime();
                    gross.push([d, Number(r.gross_omzet || 0)]);
                    nett.push([d, Number(r.nett_omzet || 0)]);
                });
                $.plot($("#salesDashChart"), [
                    { label: "Omzet Kotor", data: gross, color: "#2563eb", lines: { show:true, lineWidth:2 }, points:{ show:true, radius:2 } },
                    { label: "Omzet Bersih", data: nett, color: "#16a34a", lines: { show:true, lineWidth:2 }, points:{ show:true, radius:2 } },
                ], {
                    xaxis: {
                        mode: "time",
                        tickFormatter: function(v) {
                            var dt = new Date(v);
                            var d = dt.getDate();
                            var months = ["Jan","Feb","Mar","Apr","Mei","Jun","Jul","Agu","Sep","Okt","Nov","Des"];
                            var m = months[dt.getMonth()] || "";
                            return d + " " + m;
                        }
                    },
                    yaxis: { tickFormatter: rupiahCompactTick },
                    grid: { borderWidth:1, borderColor:"#e5e7eb", hoverable:true, clickable:true },
                    legend: { position: "ne", backgroundOpacity: 0 }
                });

                bindHoverTooltip("#salesDashChart", function(x){
                    var dt = new Date(Number(x));
                    if (isNaN(dt.getTime())) return "";
                    return indoDateLabel(dt);
                });
            }

        }]);
