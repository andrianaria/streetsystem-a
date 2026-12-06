angular.module('RollRock').service('CommonService', function() {
    this.isAdmin = function(user) {
        return user && user.role_id == "1";
    }

    this.canAccessFullOutlets = function(user) {
        return user && user.role_id == '1'
    }

    this.canAccessStock = function(user) {
        return user && (user.role_id == "1" || user.role_id == "2" || user.role_id == "3" || user.role_id == "4" || user.role_id == "5");
    }

    this.canAccessWarehouse = function(user) {
        return user && (user.role_id == "1" || user.role_id == "5");
    }

    this.getStrDate = function(month, year) {
        var mo = month+1;
        if(mo < 10) {
            mo = "0"+mo;
        }
        var strDate = year +"-"+mo;
        return strDate;
    }

    this.monthlyPicker = function() {
        return {
            formatYear: 'yy',
            initDate: null,
            startingDay: 1,
            minMode: 'month',
            datepickerMode : "'month'"
        };
    }
  });
