angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('FinanceController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state', 'CommonService',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state, CommonService) {
            $scope.suppliers = [];
            $scope.list = [];
            $scope.model = {
                account: {},
                period: new Date(),
            };

            $scope.searchStock = searchStock;
            $scope.notification = "";
            $scope.dateOptions1 = CommonService.monthlyPicker();
            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();
                $timeout(function () {
                    $scope.datepicker = { openedModel: true };
                }, 50);
            };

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
                    var url = 'php/get_account.php?f=get';
                    console.log(url);
                    $scope.accountList=[];
                    $http.get(url).success(function(data){
                        angular.forEach(data.records, function (row) {
                            $scope.accountList.push(row);
                        })

                        $scope.model.account = 1;
                        $scope.changeAccount();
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

            $scope.changeAccount = function() {
                getReportData();
            }

            function getReportData () {
                var account = $scope.model.account;
                $scope.input=[];
                $scope.cash = [];
                $scope.balance =[];
                $scope.total_refund = 0;
                $scope.total_birthday = 0;

                var url = "php/get_account.php?f=getLastBalance&id="+account;
                console.log(url);
                $http.get(url).success(function(data) {
                    $scope.balance = data.balance;
                    $scope.cash = data.cash;
                    if(data.refund.length > 0) {
                        $scope.total_refund = data.refund[0].total;
                    }
                    if(data.birthday.length > 0) {
                        $scope.total_birthday = data.birthday[0].total;
                    }
                    computeTotal();
                });
            }

            function computeTotal() {
                $scope.totalBank = 0;
                $scope.totalBalance = 0;
                $scope.totalCash = 0;
                angular.forEach($scope.balance, function(row) {
                    $scope.totalBalance += row.amount;
                });
                angular.forEach($scope.cash, function(row) {
                    $scope.totalCash += row.cash_end;
                });
                $scope.totalBank = $scope.totalBalance - $scope.totalCash - $scope.total_refund - $scope.total_birthday ;
            }

            $scope.downloadReport= function(){
                var account = $scope.model.account;
                var url = "php/get_salesdata.php?f=downloadBalance&id="+account;
                document.location.href = url;
            }

            $scope.syncData = function() {
                $scope.notification = "";
                var period = $scope.model.period || new Date();
                var strMonth = CommonService.getStrDate(period.getMonth(), period.getFullYear());
                var url = 'php/transfer_data_outlet.php?month=' + encodeURIComponent(strMonth);

                $http.get(url).success(function(data){
                    $scope.notification = "Sync selesai!";
                    toaster.pop('success', 'Success', 'Data tersimpan');
                }).error(function(err){
                    $scope.notification = "Sync gagal!";
                    toaster.pop('error', 'Error', 'Sync gagal');
                    console.error(err);
                });
            }
        }]);
