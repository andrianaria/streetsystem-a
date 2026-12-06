angular.module('RollRock').service('DataService', ['$http', 'CommonService', function($http, CommonService) {
    this.getOutlets = function(user) {
        var url = 'php/get_outlet.php';
        var outletList = [];
        return $http.get(url).then(function(response) {
            var data = response.data;
            var records = (data && Array.isArray(data.records) ? data.records : []).map(function(row) {
                // Angular select matching is type-sensitive. Use one numeric outlet
                // ID contract for all controllers consuming DataService.
                return angular.extend({}, row, {
                    id: parseInt(row.id, 10),
                    name: String(row.name || row.outlet_name || '').trim()
                });
            }).filter(function(row) {
                return row.id > 0 && row.name !== '';
            });
            if(CommonService.canAccessFullOutlets(user)) {
                outletList = records;
            } else {
                var res = String((user && user.outlet_id) || '').split(",");
                angular.forEach(res, function(outlet) {
                    angular.forEach(records, function (row) {
                        if (row.id == outlet) {
                            outletList.push(row);
                        }
                    });
                });
            }
            return outletList;
        });
    };

    this.getSuppliers = function() {
        var url = 'php/get_supplier.php?f=readSupplierDropdown';
        $http.get(url).then(function(response) {
            return response.data.records;
        });
    }
}]);
