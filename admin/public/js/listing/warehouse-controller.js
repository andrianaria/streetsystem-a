angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('WarehouseController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {
            $scope.suppliers = [];
            $scope.list = [];
            $scope.loading = false;
            $scope.total_unpaid = 0;
            var reportRequestId = 0;
            $scope.today = new Date();
            $scope.model = {
                outlet: {},
                first: new Date($scope.today.getFullYear(), $scope.today.getMonth(), 1),
                end: $scope.today
            };
            $scope.searchStock = searchStock;
            $scope.dateOptions1 = {
                formatYear: 'yy',
                initDate: null,
                startingDay: 1,
            };
            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = {'openedModel': true};
                }, 50)
            };
            $scope.openModelEndDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = {'openedEndModel': true};
                }, 50)
            };

            activate();
            function activate() {
                $scope.qcksearch = {
                    query:""
                };
                $scope.input = [];
                $scope.model.cash_date = new Date();
                //$scope.type = 'INCOME';
                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }
                    var url = 'php/get_outlet.php';
                    $scope.outletList=[];
                    $http.get(url).success(function(data){
                        if($scope.user.role_id == '1' || $scope.user.role_id == '5') {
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
                        // Keep the global option inside the ng-options source so AngularJS
                        // does not discard it when it rebuilds the select element.
                        $scope.outletList.unshift({id: 0, name: 'Semua Outlet'});
                        $scope.model.outlet = 0;
                        $scope.changeOutlet();
                    });
                });
            }

            function searchStock(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var name = ""
                    if( item.name != null ) name = item.name.toString().toLowerCase();
                    var stringSearch = name;
                    if ( !(stringSearch.indexOf(query) != -1) ) {
                        return false;
                    }
                }
                return true;
            }

            $scope.isNotAdmin = function() {
                if($scope.user && $scope.user.role_id != "1" &&  $scope.user.role_id != "5") {
                    return true;
                } else {
                    return false;
                }
            }

            $scope.changeOutlet = function() {
                getReportData();
            }

            $scope.openOption = function(item) {
                $scope.option= item;
                $scope.changeOutlet();
            }

            function getStringDate(val) {
                var mo = val.getMonth()+1;
                if(mo < 10) {
                    mo = "0"+mo;
                }
                var dt = val.getDate();
                if(dt < 10) {
                    dt = "0"+dt;
                }
                var stringDate = val.getFullYear() +"-"+mo+"-"+dt;
                return stringDate;
            }

            function getReportData () {
                if (!$scope.user || !$scope.user.id || !$scope.model.first || !$scope.model.end) return;
                var outlet = $scope.model.outlet;
                $scope.input=[];
                var requestId = ++reportRequestId;
                $scope.loading = true;
                var firstDate = getStringDate($scope.model.first);
                var endDate = getStringDate($scope.model.end);

                var url = "php/get_salesdata.php?f=getSummaryData&outlet=" + outlet+"&user="+$scope.user.id+"&first="+firstDate+"&end="+endDate;
                $http.get(url).success(function(data) {
                    if (requestId !== reportRequestId) return;
                    $scope.list = data.records;
                    $scope.total_base = data.total[0];
                    $scope.total_sales = data.total[1];
                    $scope.total_profit = data.total[2];
                    $scope.total_unpaid = 0;
                    if(data.unpaid.length > 0) {
                        $scope.total_unpaid = data.unpaid[0].total;
                    }
                    $scope.loading = false;
                }).error(function () {
                    if (requestId === reportRequestId) $scope.loading = false;
                });
            }


            $scope.downloadReport= function(){
                var outlet = $scope.model.outlet;
                $scope.input=[];
                var firstDate = getStringDate($scope.model.first);
                var endDate = getStringDate($scope.model.end);
                var url = "php/get_salesdata.php?f=downloadStockSales&outlet=" + outlet+"&user="+$scope.user.id+"&first="+firstDate+"&end="+endDate;
                document.location.href = url;
            }

            $scope.downloadStockMovement= function(){
                var outlet = $scope.model.outlet;
                $scope.input=[];
                var firstDate = getStringDate($scope.model.first);
                var endDate = getStringDate($scope.model.end);
                var url = "php/get_salesdata.php?f=downloadStockMovement&outlet=" + outlet+"&user="+$scope.user.id+"&first="+firstDate+"&end="+endDate;
                document.location.href = url;
            }

            $scope.downloadStockMovementIn= function(){
                var outlet = $scope.model.outlet;
                $scope.input=[];
                var firstDate = getStringDate($scope.model.first);
                var endDate = getStringDate($scope.model.end);
                var url = "php/get_salesdata.php?f=downloadStockMovementIn&outlet=" + outlet+"&user="+$scope.user.id+"&first="+firstDate+"&end="+endDate;
                document.location.href = url;
            }

        }]);
