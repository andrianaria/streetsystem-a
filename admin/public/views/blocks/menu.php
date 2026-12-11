<div class="bs-example">
    <ul class="nav nav-pills">
        <li> <a ui-sref="app.home"><img src="assets/rollrock-logo.png" style="width:160px;height:30px;object-fit:cover;object-position:center;vertical-align:middle;margin-right:8px" alt="Roll&amp;Rock System"></a></li>
        <li class="dropdown pull-right">
            <?php
	if( isset( $_SESSION['login'] ) ) {
?>
            <a href="#" data-toggle="dropdown" class="dropdown-toggle">
                <?php
					echo $_SESSION['login']['name'];
				?>
                <b class="caret"></b></a>
            <ul class="dropdown-menu">
                <li><a ui-sref="app.password">Ganti Password</a></li>
                <li class="divider"></li>
                <li><a href="php/do.php?action=dologout">Logout</a></li>
            </ul>
            <?php
	}
?>
        </li>
    </ul>
</div>
