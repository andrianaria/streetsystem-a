angular.module('RollRock')
  .controller('HomeController', ['$scope', '$http','$state', function ($scope, $http, $state) {
      var reportUtils = window.RollRockReportUtils || {};
      $scope.dailyMotivation = reportUtils.dailyMotivation
          ? reportUtils.dailyMotivation(new Date())
          : { emoji: '(^_^)/', text: 'Semangat hari ini, tim RollRock!' };

      $scope.model = {
          beginWeek: new Date(),
          endWeek: new Date(),
          period: new Date(),
      };

      $scope.beginWeekUTC = $scope.model.beginWeek.toUTCString();
      $scope.endWeekUTC = $scope.model.endWeek.toUTCString();
      activate();

      function activate() {
          $http.get('php/get_user.php').success(function (user) {
              // you will get user data only when session is valid.
              $scope.user = user;

              if ($scope.user == "") {
                  $state.go('app.login');
              } else {
                  var url = 'php/get_outletlist.php?f=getOutletData&outlet='+$scope.user.outlet_id;
                  console.log(url);
                  $http.get(url).success(function(data){
                      $scope.outlet = data.records[0];
                  });
                  getBonusScheme();
                  getLatestWeek();
              }

          });
      }

      function getBonusScheme() {
          var url = 'php/get_bonus.php?f=getBonus&outlet='+$scope.user.outlet_id;
          console.log(url);
          $http.get(url).success(function(data){
              $scope.bonus = data.records;
          });
      }

      function getLatestWeek() {
          var curr = new Date(); // get current date
          var first = curr.getDate() - curr.getDay(); // First day is the day of the month - the day of the week
          var last = first + 6; // last day is the first day + 6

          $scope.model.beginWeek = new Date(curr.setDate(first));
          if(first < 0) {
            curr.setMonth(curr.getMonth()+1);
          }
          $scope.model.endWeek = new Date(curr.setDate(last));

          $scope.beginWeekUTC = $scope.model.beginWeek.toUTCString();
          $scope.endWeekUTC = $scope.model.endWeek.toUTCString();

          getWeeklyData();
      }

      function getWeeklyData() {
          var beginDate = formatDateYMD($scope.model.beginWeek);
          var endDate = formatDateYMD($scope.model.endWeek);
          var url = "php/get_reportdata.php?f=getDashboardWeekly&beginDate="+beginDate+"&endDate="+endDate+ "&access=all";
          if($scope.user.role_id != '1' && $scope.user.role_id != '4') {
              url = "php/get_reportdata.php?f=getDashboardWeekly&beginDate="+beginDate+"&endDate="+endDate+ "&access="+$scope.user.outlet_id;
          }
          console.log(url);
          $http.get(url).success(function(data) {
              $scope.weekly = data.records;
          });
      }

      $scope.getPrevWeek = function() {
          var first = $scope.model.beginWeek.getDate() - 7; // First day is the day of the month - the day of the week
          var last = $scope.model.endWeek.getDate() - 7;
          $scope.model.beginWeek = new Date($scope.model.beginWeek.setDate(first));
          $scope.model.endWeek = new Date($scope.model.endWeek.setDate(last));

          $scope.beginWeekUTC = $scope.model.beginWeek.toUTCString();
          $scope.endWeekUTC = $scope.model.endWeek.toUTCString();
          getWeeklyData();
      }

      $scope.getNextWeek = function() {
          var first = $scope.model.beginWeek.getDate() + 7; // First day is the day of the month - the day of the week
          var last = $scope.model.endWeek.getDate() + 7;
          $scope.model.beginWeek = new Date($scope.model.beginWeek.setDate(first));
          $scope.model.endWeek = new Date($scope.model.endWeek.setDate(last));

          $scope.beginWeekUTC = $scope.model.beginWeek.toUTCString();
          $scope.endWeekUTC = $scope.model.endWeek.toUTCString();
          getWeeklyData();
      }

  }]);
