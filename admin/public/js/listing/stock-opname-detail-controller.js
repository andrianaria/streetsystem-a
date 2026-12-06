angular.module('RollRock')
  .controller('StockOpnameDetailController', ['$scope', '$http', '$state', '$stateParams', function ($scope, $http, $state, $stateParams) {
    $scope.stockId = $stateParams.id;
    $scope.query = '';
    $scope.items = [];
    $scope.stock = null;
    $scope.loading = true;
    $scope.error = null;

    $http.get('php/get_user.php').success(function (user) {
      $scope.user = user;
      if (!$scope.user || !$scope.user.id) {
        $state.go('app.login');
        return;
      }
      if ($scope.user.role_id != '1' && $scope.user.role_id != '4') {
        $state.go('app.home');
        return;
      }
      var detailUrl = 'php/get_stocklist.php?f=detail'
        + '&outlet=' + encodeURIComponent($stateParams.outlet || '')
        + '&user=' + encodeURIComponent($scope.user.id)
        + '&id=' + encodeURIComponent($scope.stockId || '');
      $http.get(detailUrl).success(function (data) {
        $scope.loading = false;
        $scope.stock = data && data.stock ? data.stock : null;
        $scope.items = data && data.items ? data.items : [];
      }).error(function (data) {
        $scope.loading = false;
        $scope.error = data && data.message ? data.message : 'Detail stock opname tidak dapat dimuat.';
      });
    });

    $scope.filteredItems = function () {
      var query = String($scope.query || '').toLowerCase().trim();
      if (!query) return $scope.items;
      return $scope.items.filter(function (item) {
        var text = [item.product, item.ingredient_id, item.unit, item.supplier, item.remarks, item.stock, item.value].join(' ').toLowerCase();
        return text.indexOf(query) !== -1;
      });
    };

    $scope.back = function () {
      $state.go('app.stockopnamehistory');
    };
  }]);
