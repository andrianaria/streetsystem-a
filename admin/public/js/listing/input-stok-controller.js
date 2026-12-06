angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('InputStokController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {
            $scope.suppliers = [];
            $scope.model = {
                outlet: {}
            };
            $scope.qcksearch = {
                query:""
            };
            $scope.searchIngredient = searchIngredient;
            $scope.fillStock = false;
            activate();

            function activate() {

                $scope.qcksearch = {
                    query:""
                };
                $scope.ingredients = [];
                $scope.model.stockTakingDate = new Date();
                // hour/minute dropdowns
                $scope.hours = [];
                for (var h = 0; h <= 24; h++) {
                    $scope.hours.push(("0" + h).slice(-2));
                }
                $scope.minutes = [];
                for (var m = 0; m <= 59; m++) {
                    $scope.minutes.push(("0" + m).slice(-2));
                }

                var now = new Date();
                $scope.model.stockTakingHour = ("0" + now.getHours()).slice(-2);
                $scope.model.stockTakingMinute = ("0" + now.getMinutes()).slice(-2);

                $scope.onStockTakingTimeChange = function () {
                    // If user selects 24, only allow 24:00
                    if ($scope.model.stockTakingHour === "24") {
                        $scope.model.stockTakingMinute = "00";
                    }
                };

                $scope.openStockTakingDate = function ($event) {
                    $event.preventDefault();
                    $event.stopPropagation();
                    $timeout(function () {
                        $scope.datepicker = $scope.datepicker || {};
                        $scope.datepicker.openedStockTakingDate = true;
                    }, 50);
                };

                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }

                    var url = 'php/get_outlet.php';
                    console.log(url);
                    $scope.outletList=[];

                    $http.get(url).success(function(data){
                        if($scope.user.role_id == '1' || $scope.user.role_id == '4'  ) {
                            $scope.outletList = data.records;
                        } else {
                            var res = $scope.user.outlet_id.split(",");
                            angular.forEach(res, function(outlet) {
                                angular.forEach(data.records, function (row) {
                                    if (row.id == outlet) {
                                        $scope.outletList.push(row);
                                    }
                                })
                            })
                        }
                        $scope.model.outlet = $scope.outletList[0].id;
                        $scope.changeOutlet();
                    });
                });
            }

            $scope.changeOutlet = function (fraction) {
                $scope.submitted = false;
                $scope.stockToday = [];
                var outlet = $scope.model.outlet;

                // Default UI date/time to now; will be overwritten if an existing draft has saved values.
                var now0 = new Date();
                $scope.model.stockTakingDate = new Date(now0.getFullYear(), now0.getMonth(), now0.getDate());
                $scope.model.stockTakingHour = ("0" + now0.getHours()).slice(-2);
                $scope.model.stockTakingMinute = ("0" + now0.getMinutes()).slice(-2);

                var todayDate = new Date();
                todayDate.setDate(todayDate.getDate() - 5);
                var mo = todayDate.getMonth()+1;
                if(mo < 10) {
                    mo = "0"+mo;
                }
                var dt = todayDate.getDate();
                if(dt < 10) {
                    dt = "0"+dt;
                }
                var stringDate = todayDate.getFullYear() +"-"+mo+"-"+dt;
                var url = 'php/get_stocklist.php?f=checktoday&outlet='+outlet+'&date='+stringDate;
                console.log(url);

                $http.get(url).success(function(data){
                    $scope.stockToday = data.records;
                    if( $scope.stockToday.length > 0) {
                        $scope.fillStock = true;
                        $scope.stockId =  $scope.stockToday[0].stock_id;
                        $scope.stockType = $scope.stockToday[0].type;
                        $scope.stockStatus = $scope.stockToday[0].status;
                        $scope.totalValue = $scope.stockToday[0].total_value;
                        // load existing stock taking date/time if present
                        if ($scope.stockToday[0].date_of_stock_taking) {
                            $scope.model.stockTakingDate = new Date($scope.stockToday[0].date_of_stock_taking);
                        }
                        if ($scope.stockToday[0].time_of_stock_taking) {
                            var parts = $scope.stockToday[0].time_of_stock_taking.split(":");
                            if (parts.length >= 2) {
                                $scope.model.stockTakingHour = ("0" + parts[0]).slice(-2);
                                $scope.model.stockTakingMinute = ("0" + parts[1]).slice(-2);
                            }
                        }

                        $scope.submitted = ($scope.stockStatus == 'PUBLISHED');
                        //if($scope.stockType == 'FRACTION') {
                            getFractionStock(outlet);
                       // }
                        //else {
                            //getStock(outlet);
                       // }
                    } else {
                        $scope.fillStock = false;
                    }
                });
            }

            function getStock(outlet) {
                var url = 'php/get_stocklist.php?outlet=' + outlet+"&id="+$scope.stockId;
                console.log(url);
                $scope.ingredients = [];

                $http.get(url).success(function (data) {
                    $scope.ingredients = data.records;
                });
            }
            function getFractionStock(outlet) {
                var url = 'php/get_stocklist.php?f=getFraction&outlet=' + outlet+"&id="+$scope.stockId;
                console.log(url);
                $scope.ingredients = [];

                $http.get(url).success(function (data) {
                    $scope.ingredients = data.records;
                    if(!$scope.ingredients || $scope.ingredients.length === 0) {
                        // If header exists but no detail rows, treat as no stock yet.
                        $scope.fillStock = false;
                    }
                });
            }

            $scope.createStock = function (fraction) {
                var outlet = $scope.model.outlet;

                // Always default new stock (draft) date & time to "now"
                // so it doesn't accidentally reuse old values from previous draft/outlet.
                var now = new Date();
                $scope.model.stockTakingDate = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                $scope.model.stockTakingHour = ("0" + now.getHours()).slice(-2);
                $scope.model.stockTakingMinute = ("0" + now.getMinutes()).slice(-2);
                if ($scope.model.stockTakingHour === "24") {
                    $scope.model.stockTakingMinute = "00";
                }

                var stockDate = formatDateYMD($scope.model.stockTakingDate);
                var stockTime =
                    ($scope.model.stockTakingHour || "00") +
                    ":" +
                    ($scope.model.stockTakingMinute || "00");
                var url = 'php/get_stocklist.php?f=create&outlet=' + outlet+
                    "&user="+$scope.user.id+
                    "&fraction="+fraction+
                    "&date_of_stock_taking="+encodeURIComponent(stockDate)+
                    "&time_of_stock_taking="+encodeURIComponent(stockTime)+
                    "&debug=1";
                console.log(url);

                $http.get(url).success(function (data) {
                    if(data && data.success == 1) {
                        $scope.fillStock = true;
                        $scope.changeOutlet(fraction);
                        return;
                    }

                    var msg = (data && data.message) ? data.message : 'Gagal membuat stock draft';
                    if(data && data.error) {
                        msg = data.error + ': ' + msg;
                    }
                    if(data && data.debug) {
                        console.dir(data.debug);
                    }
                    toaster.pop('error', 'Error', msg);
                });
            }

            function searchIngredient(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var product = ""
                    if( item.product != null ) product = item.product.toString().toLowerCase();
                    var stringSearch = product;
                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            $scope.saveStock = function (item) {
                var outlet = $scope.model.outlet;
                var id = item.id;
                var stock = item.stock;
                var stock_id = item.stock_id;
                var value = $scope.checkValue(item);

                $scope.totalValue = $scope.totalValue - item.value + value;
                item.value = value;

                var url = 'php/get_stocklist.php?f=saveStock&outlet=' + outlet+"&user="+$scope.user.id+"&id="+id+"&stock="+stock+"&value="+value+"&stockid="+stock_id;
                console.log(url);

                $http.get(url).success(function (data) {
                    console.log("stock saved");
                });
            }

            $scope.saveRemarks = function (item) {
                var outlet = $scope.model.outlet;
                var id = item.id;
                var catatan = item.catatan;

                var url = 'php/get_stocklist.php?f=saveRemarks&outlet=' + outlet+"&user="+$scope.user.id+"&id="+id+"&remarks="+encodeURIComponent(catatan);
                console.log(url);

                $http.get(url).success(function (data) {
                    console.log("Remarks saved");
                });
            }

            $scope.checkValue = function (item) {
                // For FRACTION stock opname, backend provides `price` as cost-per-fraction-unit already.
                return item.stock * item.price;
            }

            $scope.emailOwner = function() {
                var outlet = $scope.model.outlet;
                var url = 'php/get_stocklist.php?f=emailOwner&outlet=' + outlet+"&user="+$scope.user.id+"&id="+$scope.stockId;
                console.log(url);

                $http.get(url).success(function (data) {;
                    if(data == 1) {
                        toaster.pop('success', 'Success', 'Email Terkirim');
                    } else {
                        toaster.pop('error', 'Error', 'Something Wrong. Hubungi Admin');
                    }
                    $scope.changeOutlet();
                });
            }

            $scope.publishStock = function() {
                var outlet = $scope.model.outlet;
                var url = 'php/get_stocklist.php?f=publish&outlet=' + outlet + "&user=" + $scope.user.id + "&id=" + $scope.stockId;
                $http.get(url).success(function() {
                    toaster.pop('success', 'Success', 'Stock published');
                    $scope.changeOutlet();
                });
            }

            $scope.deleteDraft = function() {
                var outlet = $scope.model.outlet;
                var url = 'php/get_stocklist.php?f=deleteDraft&outlet=' + outlet + "&user=" + $scope.user.id + "&id=" + $scope.stockId;
                $http.get(url).success(function() {
                    toaster.pop('success', 'Success', 'Draft deleted');
                    $scope.changeOutlet();
                });
            }

            $scope.saveStockTakingDateTime = function() {
                var outlet = $scope.model.outlet;
                var stockDate = formatDateYMD($scope.model.stockTakingDate);
                var stockTime =
                    ($scope.model.stockTakingHour || "00") +
                    ":" +
                    ($scope.model.stockTakingMinute || "00");
                var url = 'php/get_stocklist.php?f=saveStockTakingDateTime&outlet=' + outlet +
                    "&user=" + $scope.user.id +
                    "&id=" + $scope.stockId +
                    "&date_of_stock_taking=" + encodeURIComponent(stockDate) +
                    "&time_of_stock_taking=" + encodeURIComponent(stockTime);
                $http.get(url).success(function (data) {
                    if (data && data.success == 1) {
                        toaster.pop('success', 'Success', 'Date/time saved');
                    } else {
                        toaster.pop('error', 'Error', 'Failed to save date/time');
                    }
                });
            }

            $scope.viewRecommendation = function() {
                var outlet = $scope.model.outlet;
                $window.location.href = ('php/view_stock.php?f=viewRekomendasi&outlet=' + outlet+"&user="+$scope.user.id+"&id="+$scope.stockId);
                console.log(url);
            }
        }]);
