angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('RestockController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {
            $scope.suppliers = [];
            $scope.list = [];
            $scope.searchStock = searchStock;
            $scope.hideZeroSafety = false;
            $scope.hideSafe = false;

            activate();
            function activate() {
                $scope.qcksearch = {
                    query:""
                };
                $scope.input = [];

                $scope.user_role =  [];
                $http.get('php/get_user.php').success(function(user){
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }
                    var url = 'php/get_outlet.php';
                    getReportData();
                });
            }

            function searchStock(item) {
                if( $scope.qcksearch.query != null ) {
                    var query = $scope.qcksearch.query.toLowerCase();
                    var name = ""
                    if( item.name != null ) name = item.name.toString().toLowerCase();
                    var stringSearch = name;
                    if ($scope.hideZeroSafety && Number(item.safety_stock) === 0) {
                        return false;
                    }
                    if ($scope.hideSafe && $scope.recommendedRestock(item) <= 0) {
                        return false;
                    }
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

            function getReportData () {
                var url = "php/get_salesdata.php?f=listRestock";
                $http.get(url).success(function(data) {
                    $scope.list = data.records;
                });
            }

            $scope.recommendedRestock = function (row) {
                return Math.max(0, Number(row.safety_stock || 0) - Number(row.stock_available || 0) - Number(row.qty_pending || 0));
            };

            $scope.needsRestock = function (row) {
                return $scope.recommendedRestock(row) > 0;
            };

            $scope.restockPriority = function (row) {
                return $scope.needsRestock(row) ? 0 : 1;
            };

            $scope.updateSafetyStock = function (row) {
                var value = Math.max(0, parseInt(row.safety_stock, 10) || 0);
                row.safety_stock = value;
                row.safetySaving = true;
                $http.post('php/get_salesdata.php?f=updateSafetyStock', {
                    id: row.id,
                    safety_stock: value
                }).success(function (data) {
                    if (!data.success) toaster.pop('error', 'Gagal', data.message || 'Safety stock tidak tersimpan.');
                }).error(function () {
                    toaster.pop('error', 'Gagal', 'Safety stock tidak tersimpan.');
                }).finally(function () {
                    row.safetySaving = false;
                });
            };


            $scope.downloadReport= function(){
                var url = "php/get_salesdata.php?f=downloadListRestock" +
                    "&q=" + encodeURIComponent($scope.qcksearch.query || '') +
                    "&hide_zero_safety=" + ($scope.hideZeroSafety ? '1' : '0') +
                    "&hide_safe=" + ($scope.hideSafe ? '1' : '0');
                // Navigate directly so the browser handles the XLSX response as a download,
                // without Angular trying to render the binary response as a route.
                $window.location.assign(url);
            }

        }]);
