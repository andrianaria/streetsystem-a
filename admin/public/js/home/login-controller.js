angular.module('RollRock')
    .controller('LoginController', ['$scope', '$http','$state', function ($scope, $http, $state) {
        document.body.classList.add('login-active');
        $scope.$on('$destroy', function () {
            document.body.classList.remove('login-active');
        });
    }]);
