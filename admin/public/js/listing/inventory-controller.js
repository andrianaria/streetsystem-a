angular.module("RollRock").controller("InventoryController", [
    "$scope",
    "$http",
    "$state",
    function ($scope, $http, $state) {
        $scope.items = [];
        $scope.filteredItems = [];
        $scope.totalValue = 0;
        $scope.filteredTotalValue = 0;
        $scope.qcksearch = { query: "" };
        $scope.loading = false;
        $scope.showZeroStock = false;
        $scope.activeTab = "general"; // general | equipment
        $scope.stats = { total_items: 0, shown_items: 0, negative_items: 0 };

        $scope.activate = function () {
            $http.get("php/get_user.php").success(function (user) {
                $scope.user = user;
                if (!$scope.user || !$scope.user.id) {
                    $state.go("app.login");
                    return;
                }

                $scope.loadInventory();
            });
        };

        $scope.loadInventory = function () {
            $scope.loading = true;
            $scope.items = [];
            $scope.filteredItems = [];
            $scope.totalValue = 0;
            $scope.filteredTotalValue = 0;

            var url = "php/get_inventory.php";
            $http.get(url).success(function (data) {
                $scope.loading = false;
                if (data && data.success == 1) {
                    $scope.items = data.records || [];
                    $scope.totalValue = data.total_value || 0;
                    $scope.applyFilter();
                }
            }).error(function () {
                $scope.loading = false;
            });
        };

        $scope.downloadXls = function () {
            // Trigger file download
            window.location.href = "php/download_inventory.php?tab=" + encodeURIComponent($scope.activeTab || "general");
        };

        $scope.applyFilter = function () {
            var showZero = !!$scope.showZeroStock;
            var query = ($scope.qcksearch && $scope.qcksearch.query ? String($scope.qcksearch.query) : "").toLowerCase();
            var shown = [];
            var shownTotal = 0;
            var negativeCount = 0;
            var all = ($scope.items || []);

            all.forEach(function (row) {
                var cat = (row && row.category ? String(row.category) : "");
                var isEquipment = (cat.toUpperCase() === "EQUIPMENT");
                if (($scope.activeTab === "equipment" && !isEquipment) || ($scope.activeTab === "general" && isEquipment)) return;

                var stock = Number(row && row.stock_available != null ? row.stock_available : 0);
                if (stock < 0) negativeCount++;

                if (query) {
                    var name = (row && row.name ? String(row.name) : "").toLowerCase();
                    if (name.indexOf(query) === -1) return;
                }
                // Negative stock is still shown (with warning); zero stock hidden unless checkbox enabled.
                if (stock >= 0 && stock === 0 && !showZero) return;

                shown.push(row);
                shownTotal += Number(row && row.value != null ? row.value : 0);
            });
            $scope.filteredItems = shown;
            $scope.filteredTotalValue = shownTotal;
            $scope.stats = {
                total_items: all.length,
                shown_items: shown.length,
                negative_items: negativeCount,
            };
        };

        $scope.setTab = function (tab) {
            $scope.activeTab = tab;
            $scope.applyFilter();
        };
    },
]);
