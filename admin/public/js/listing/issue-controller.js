angular.module('RollRock').filter('capitalize', function() {
    return function(input) {
        return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
    }
});
angular.module('RollRock')
    .controller('IssueController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
        function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {

            activate();

            $scope.reportIssue = "";
            function activate() {
                $http.get('php/get_user.php').success(function(user) {
                    // you will get user data only when session is valid.
                    $scope.user = user;
                    if ($scope.user == null || $scope.user.id == null) {
                        $state.go('app.login');
                    }
                    console.dir($scope.user);
                });
            }

            $scope.emailIssue = function() {

                var issue = $scope.reportissue;
                var myEscapedJSONString = encodeURIComponent(issue);
                var outlet = $scope.user.outlet_id;
                var url = 'php/get_stocklist.php?f=emailIssue&issue=' + myEscapedJSONString+"&user="+$scope.user.id+"&outlet="+outlet;
                console.log(url);

                $http.get(url).success(function (data) {

                    console.log(data);
                    if(data == 1) {
                        toaster.pop('success', 'Success', 'Email Terkirim');
                    } else {
                        toaster.pop('error', 'Error', 'Something Wrong. Hubungi Admin');
                    }

                });
            }

        }]);
