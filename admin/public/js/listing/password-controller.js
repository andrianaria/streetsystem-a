angular.module('RollRock').directive("passwordVerify", function() {
    return {
        require: "ngModel",
        scope: {
            passwordVerify: '='
        },
        link: function(scope, element, attrs, ctrl) {
            scope.$watch(function() {
                var combined;

                if (scope.passwordVerify || ctrl.$viewValue) {
                    combined = scope.passwordVerify + '_' + ctrl.$viewValue;
                }
                return combined;
            }, function(value) {
                if (value) {
                    ctrl.$parsers.unshift(function(viewValue) {
                        var origin = scope.passwordVerify;
                        if (origin !== viewValue) {
                            ctrl.$setValidity("passwordVerify", false);
                            return undefined;
                        } else {
                            ctrl.$setValidity("passwordVerify", true);
                            return viewValue;
                        }
                    });
                }
            });
        }
    };
});

angular.module('RollRock')
    .controller('PasswordController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state',
function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state) {
    activate();
    function activate() {
        $scope.user_role =  [];
        $http.get('php/get_user.php').success(function(user){
            // you will get user data only when session is valid.
            $scope.user = user;

            if($scope.user == null || $scope.user.id == null ) {
                $state.go('app.login');
            }
        });
    }

    $scope.savePassword = function () {

        var url = "php/get_userlist.php?f=save&field=user_password&val="+$scope.user.password+"&id="+$scope.user.id;
        console.log(url);

        $http.get(url).success(function (data) {
            toaster.pop('success', 'Success', 'Password baru tersimpan');
        });
    }
}]);
