angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('RecapController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {

            $scope.suppliers = [];
            $scope.model = {
                outlet: {},
                period: new Date(),
                payment: {},
            };


            $scope.dateOptions1 = {
                formatYear: 'yy',
                initDate: null,
                startingDay: 1,
                minMode: 'month',
                datepickerMode : "'month'"
            };

            $scope.option  = 12;


            $scope.openModelStartDate = function ($event) {
                $event.preventDefault();
                $event.stopPropagation();

                $timeout(function () {
                    $scope.datepicker = {'openedModel': true};
                }, 50)
            };


            activate();

            function activate() {

                $scope.input = [];

                $scope.model.cash_date = new Date();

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
                        if($scope.user.role_id == '1') {
                            $scope.outletList = data.records;
                        } else {1
                            var res = $scope.user.outlet_id.split(",");
                            angular.forEach(res, function(outlet) {
                                angular.forEach(data.records, function (row) {
                                    if (row.id == outlet) {
                                        $scope.outletList.push(row);
                                    }
                                })
                            })
                        }

                        var url = 'php/get_outletlist.php?f=getPaymentList';
                        console.log(url);
                        $scope.paymentList=[];
                        $http.get(url).success(function(data) {
                            $scope.paymentList = data.records;
                            $scope.model.payment = $scope.paymentList[0].payment_id;
                        });

                        $scope.model.outlet = $scope.outletList[0].id;

                        $scope.changeOutlet();

                    });
                });
            }

            $scope.changeOutlet = function() {
                getRecap($scope.option);
            }

            $scope.openOption = function() {
                $scope.option= $scope.model.payment;
                $scope.changeOutlet();
            }

            function getRecap(paymentId) {
                var outlet = $scope.model.outlet;
                $scope.input=[];

                //console.log($scope.model.period);

                var mo = $scope.model.period.getMonth()+1;
                if(mo < 10) {
                    mo = "0"+mo;
                }
                var strDate = $scope.model.period.getFullYear() +"-"+mo;
                var dtNow = $scope.model.period.getFullYear() +"-"+mo+"-01";

                //prev month

                var mo = $scope.model.period.getMonth();
                var yr = $scope.model.period.getFullYear();
                if(mo == 0) {
                    mo = 12;
                    yr = yr - 1;
                }
                if(mo < 10) {
                    mo = "0"+mo;
                }

                var strPrev = yr +"-"+mo;

                //two months ago
                var mo = $scope.model.period.getMonth()-1;
                var yr = $scope.model.period.getFullYear();
                if(mo == 0) {
                    mo = 12;
                    yr = yr - 1;
                }
                if(mo < 10) {
                    mo = "0"+mo;
                }

                var strPrev2 = yr +"-"+mo;



                var url = "php/get_reportdata.php?f=getRecap&outletId=" + outlet+"&user="+$scope.user.id+"&cashDate="+strDate+"&paymentId="+paymentId;
                console.log(url);

                $http.get(url).success(function(data) {
                    $scope.total =0;
                    $scope.recapData = data.records;
                    console.dir($scope.recapData);
                    angular.forEach($scope.recapData, function(row) {
                        $scope.total += row['amount_net'];
                    });
                });
            }
        }]);
