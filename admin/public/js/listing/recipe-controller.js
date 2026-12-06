angular.module('RollRock').filter('capitalize', function() {
	return function(input) {
			return (!!input) ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase() : '';
	}
});
angular.module('RollRock')
	.controller('RecipeController', ['$scope', '$http', '$resource','$modal','toaster', '$window', '$timeout', '$state', '$filter',
function ($scope, $http, $resource,$modal, toaster,$window, $timeout, $state, $filter) {
	$scope.model = {
		menu: {}
	}
    $scope.disableForm = false;

	$scope.base_price = 0;
	$scope.unit_price = 0;
	$scope.profit = 0;
	$scope.percentage = 0;
    $scope.cogs = [];
	activate();

	function activate() {
        $scope.user_role =  [];
        $http.get('php/get_user.php').success(function(user){
            // you will get user data only when session is valid.
            $scope.user = user;
            if($scope.user == null || $scope.user.id == null) {
                $state.go('app.login');
            } else {
                $scope.disableForm = ($scope.user.role_id != 1);
            }

            var url = 'php/get_pos_catalog.php?f=getAll';
            console.log(url);
            $scope.menuList=[];

            $http.get(url).success(function(data){
                $scope.menuList = data.records;

                $scope.model.menu = $scope.menuList[0].id;
                $scope.getIngredients();
                $scope.changeMenu();
            });
        });
	}

	$scope.changeMenu = function () {
        $scope.cogs = [];
        getMenuPrice($scope.menuList.find(x => x.id == $scope.model.menu));
        calculate();
        var url = 'php/get_pos_catalog.php?f=getRecipe&id='+$scope.model.menu;
        console.log(url);
        $http.get(url).success(function(data){
            $scope.cogs = data.records;
            console.dir($scope.cogs);
            addIngredientRow();
        });
	}

    $scope.getIngredients = function () {
        var url = 'php/get_stock_usage.php?f=getAllIngredients';
        console.log(url);

        $scope.ingredients = [];

        $http.get(url).success(function(data){
            $scope.ingredients = data.records;
        });
    }

    $scope.checkIngredients = function(row, index) {
        var filtered_data = $filter('filter')($scope.ingredients, {id: row.ingredient_id});
        var data = filtered_data.find(x => x.id == row.ingredient_id);
        var cost = (data.price / data.fraction)* row.measurement;
        row.unit = data.unit;
        row.cost = cost;
        row.is_product = data.is_product;
        sumCost();
    }

    $scope.saveData = function() {
        console.dir($scope.cogs);
        $http({
            method: 'POST',
            url: "php/get_pos_catalog.php?f=save&id="+$scope.model.menu+"&base="+$scope.base_price,
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            data: {
                cogs: $scope.cogs,
            }
        })
        .success(function (data) {
            console.dir(data);
            toaster.pop('success', 'Success', 'Data tersimpan');
        });
    }

	addIngredientRow = function () {
        //loop data
        for(var i = $scope.cogs.length+1;i<=25; i++) {
            var data = {
                no:i,
                ingredient_id: "",
                unit:"",
                measurement:0,
                remarks :"",
                cost:0,
                is_product: 0
            }
            $scope.cogs.push(data);
        }
	}

    getMenuPrice = function(menu) {
        $scope.base_price = menu.base_price;
        $scope.unit_price = menu.unit_price;
    }

    calculate = function() {
        $scope.profit = $scope.unit_price - $scope.base_price;
        $scope.percentage = ($scope.base_price / $scope.unit_price) * 100;
    }

    sumCost = function() {
        $scope.base_price = 0;
        angular.forEach($scope.cogs, function(item) {
            $scope.base_price += parseFloat(item.cost);
        });
        calculate();
    }

    $scope.downloadReport= function(){
        var url = "php/get_pos_catalog.php?f=downloadCost";
        document.location.href = url;
    }

    $scope.downloadReport= function(){
        var url = "php/get_pos_catalog.php?f=downloadDetail";
        document.location.href = url;
    }
}]);
