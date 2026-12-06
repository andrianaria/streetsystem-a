angular.module("RollRock").filter("capitalize", function () {
    return function (input) {
        return !!input
            ? input.charAt(0).toUpperCase() + input.substr(1).toLowerCase()
            : "";
    };
});
angular.module("RollRock").controller("PendingPOController", [
    "$scope",
    "$http",
    "$resource",
    "$modal",
    "toaster",
    "$window",
    "$timeout",
    "$state",
    function (
        $scope,
        $http,
        $resource,
        $modal,
        toaster,
        $window,
        $timeout,
        $state
    ) {
        $scope.list = [];
        $scope.visiblePO = [];
        $scope.today = new Date();
        $scope.searchStock = searchStock;
        $scope.paymentStatuses = ["pending", "finished", "void"];
        $scope.paymentFilter = "all";
        $scope.page = 1;
        $scope.pageSize = 50;
        $scope.model = {
            first: new Date(
                $scope.today.getFullYear(),
                $scope.today.getMonth(),
                1
            ),
            end: $scope.today,
        };
        $scope.status = ["active", "pending", "void", "finished"];
        $scope.dateOptions1 = {
            formatYear: "yy",
            initDate: null,
            startingDay: 1,
        };
        $scope.openModelStartDate = function ($event) {
            $event.preventDefault();
            $event.stopPropagation();
            $timeout(function () {
                $scope.datepicker = { openedModel: true };
            }, 50);
        };
        $scope.openModelEndDate = function ($event) {
            $event.preventDefault();
            $event.stopPropagation();
            $timeout(function () {
                $scope.datepicker = { openedEndModel: true };
            }, 50);
        };


        activate();
        function activate() {
            $scope.qcksearch = {
                query: "",
            };
            $scope.model.status = "all";
            $scope.input = [];
            //$scope.type = 'INCOME';
            $scope.user_role = [];
            $http.get("php/get_user.php").success(function (user) {
                // you will get user data only when session is valid.
                $scope.user = user;
                if ($scope.user == null || $scope.user.id == null) {
                    $state.go("app.login");
                }
                getReportData();
            });
        }

        $scope.changeStatus = function () {
            $scope.page = 1;
            getReportData();
        };

        $scope.changePeriod = function () {
            if (!$scope.model.first || !$scope.model.end || $scope.model.first > $scope.model.end) {
                return;
            }
            $scope.page = 1;
            getReportData();
        };

        function searchStock(item) {
            if ($scope.qcksearch.query != null) {
                var query = $scope.qcksearch.query.toLowerCase();
                var code = "";
                if (item.code != null)
                    code = item.code.toString().toLowerCase();
                var supplier_name = "";
                if (item.supplier_name != null)
                    supplier_name = item.supplier_name.toString().toLowerCase();

                var stringSearch = code + supplier_name;
                if (!(stringSearch.indexOf(query) != -1)) {
                    return false;
                }
            }
            return true;
        }

        getStringDate = function (val) {
            var mo = val.getMonth() + 1;
            if (mo < 10) {
                mo = "0" + mo;
            }
            var dt = val.getDate();
            if (dt < 10) {
                dt = "0" + dt;
            }
            var stringDate = val.getFullYear() + "-" + mo + "-" + dt;
            return stringDate;
        };

        function getReportData() {
            var status = $scope.model.status;
            var firstDate = getStringDate($scope.model.first);
            var endDate = getStringDate($scope.model.end);
            var url =
                "php/get_salesdata.php?f=getAllPo&status=" +
                encodeURIComponent(status || 'all') +
                "&first=" +
                encodeURIComponent(firstDate) +
                "&end=" +
                encodeURIComponent(endDate);
            $http.get(url).success(function (data) {
                $scope.list = data.records || [];
                $scope.page = 1;
                $scope.refreshPageRows();
            }).error(function () {
                $scope.list = [];
                $scope.visiblePO = [];
                toaster.pop("error", "Gagal", "Data Purchase Order tidak dapat dimuat.");
            });
        }

        $scope.resetPage = function () {
            $scope.page = 1;
            $scope.refreshPageRows();
        };

        $scope.filteredPO = function () {
            var query = ($scope.qcksearch.query || '').toLowerCase();
            return $scope.list.filter(function (row) {
                var searchable = String(row.code || '').toLowerCase() + ' ' + String(row.supplier_name || '').toLowerCase();
                var matchesQuery = !query || searchable.indexOf(query) !== -1;
                var status = String(row.document_status || '').toLowerCase();
                var payment = String(row.payment_status || '').toLowerCase();
                var matchesStatus = !$scope.model.status || $scope.model.status === 'all' || status === String($scope.model.status).toLowerCase();
                var matchesPayment = !$scope.paymentFilter || $scope.paymentFilter === 'all' || payment === String($scope.paymentFilter).toLowerCase();
                var matchesFiles = !$scope.showNoFiles || Number(row.file_count) === 0;
                return matchesQuery && matchesStatus && matchesPayment && matchesFiles;
            });
        };

        $scope.pageStart = function () {
            return ($scope.page - 1) * $scope.pageSize;
        };

        $scope.paginatedPO = function () {
            var rows = $scope.filteredPO();
            var start = $scope.pageStart();
            return rows.slice(start, start + $scope.pageSize);
        };

        $scope.refreshPageRows = function () {
            var count = $scope.pageCount();
            if ($scope.page > count) $scope.page = count;
            var rows = $scope.filteredPO();
            var start = $scope.pageStart();
            $scope.visiblePO = rows.slice(start, start + $scope.pageSize);
        };

        $scope.pageCount = function () {
            return Math.max(1, Math.ceil($scope.filteredPO().length / $scope.pageSize));
        };

        $scope.previousPage = function () {
            if ($scope.page > 1) {
                $scope.page--;
                $scope.refreshPageRows();
            }
        };

        $scope.nextPage = function () {
            if ($scope.page < $scope.pageCount()) {
                $scope.page++;
                $scope.refreshPageRows();
            }
        };

        $scope.$watch('qcksearch.query', $scope.refreshPageRows);
        $scope.$watch('paymentFilter', $scope.refreshPageRows);
        $scope.$watch('showNoFiles', $scope.refreshPageRows);
        $scope.$watch('page', $scope.refreshPageRows);
        $scope.$watchCollection('list', $scope.refreshPageRows);

        $scope.isOverdue = function (row) {
            if (!row.due_date || String(row.payment_status).toLowerCase() === 'finished') return false;
            var dueDate = new Date(row.due_date);
            var today = new Date();
            today.setHours(0, 0, 0, 0);
            return !isNaN(dueDate.getTime()) && dueDate < today;
        };

        $scope.isPaid = function (row) {
            return String(row.payment_status).toLowerCase() === 'finished';
        };

        $scope.saveChanges = function (row) {
            var shipping = parseFloat(row["shipping_charges"]);
            var total = shipping + parseFloat(row["subtotal_nett"]);
            row["total_bill"] = total;
            $http({
                method: "POST",
                url: "php/get_salesdata.php?f=savePurchaseOrder",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded",
                },
                data: {
                    input: row,
                },
            }).success(function (data) {
                toaster.pop("success", "Success", "Data tersimpan");
            });
        };

        // Function to toggle attachment view
        $scope.toggleAttachments = function (row) {
            row.showAttachments = !row.showAttachments;

            if (row.showAttachments && !row.attachments) {
                getAttachments(row);
            }
        };

        getAttachments = function (row) {
            var url =
                "php/get_salesdata.php?f=getAllAttachment&ref_id=" + row.id;
            $http.get(url).success(function (data) {
                row.attachments = data.records;
            });
        };

        $scope.uploadFile = function (row) {
            var namaFile = row.remarks;
            var fileInput = document.getElementById("upload_" + row.id);
            var file = fileInput.files[0];

            if (!file) {
                alert("Tolong pilih file yang akan diupload!");
                return;
            }

            if (file.size > 3 * 1024 * 1024) {
                alert("File tidak bisa lebih besar dari 3MB!");
                return;
            }

            // 1) minta pre-signed URL
            $http
                .post("php/post_attachment.php", {
                    ref_id: row.id,
                    filename: file.name,
                    content_type: file.type,
                    size: file.size,
                })
                .then(function (res) {
                    if (!res.data || !res.data.ok) {
                        throw new Error(
                            res.data && res.data.message
                                ? res.data.message
                                : "Gagal generate upload url"
                        );
                    }

                    var uploadUrl = res.data.upload_url;
                    var objectUrl = res.data.object_url;
                    var s3Key = res.data.s3_key;

                    // 2) upload ke S3 (PUT)
                    return $http
                        .put(uploadUrl, file, {
                            headers: {
                                "Content-Type": file.type,
                            },
                        })
                        .then(function () {
                            // 3) simpan ke DB
                            return $http.post(
                                "php/get_salesdata.php?f=saveAttachment",
                                {
                                    ref_id: row.id,
                                    url: objectUrl,
                                    remarks: namaFile,
                                    s3_key: s3Key,
                                }
                            );
                        });
                })
                .then(function (saveRes) {
                    toaster.pop(
                        "success",
                        "Success",
                        'Upload Sukses: <a href="' +
                            (saveRes.config.data.url || "") +
                            '" target="_blank">Lihat File</a>',
                        10000,
                        "trustedHtml"
                    );

                    row.file_count += 1;
                    getAttachments(row);
                })
                .catch(function (err) {
                    console.error(err);
                    toaster.pop(
                        "error",
                        "Error",
                        "Upload gagal: " + (err.message || "unknown error")
                    );
                });
        };

        $scope.deleteFile = function (file, row) {
            if (!confirm("Apakah mau menghapus file ini?")) return;
            $http
                .post("php/get_salesdata.php?f=deleteAttachment", {
                    file_id: file.id,
                })
                .then(function (res) {
                    if (!res.data || res.data.ok !== true) {
                        throw new Error(
                            res.data && res.data.message
                                ? res.data.message
                                : "Delete gagal"
                        );
                    }

                    toaster.pop("success", "Success", "File telah dihapus!");

                    // Remove from UI
                    var index = row.attachments.indexOf(file);
                    if (index !== -1) row.attachments.splice(index, 1);
                    row.file_count -= 1;
                })
                .catch(function (err) {
                    console.error(err);
                    toaster.pop(
                        "error",
                        "Error",
                        "Gagal menghapus file: " + (err.message || "unknown")
                    );
                });
        };
    },
]);
