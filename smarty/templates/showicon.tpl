<div class="row flex-row tokenouterspace" >
    <div class="col-lg-12 col-sm-12" >
        <h4>Icon to delete</h4>
    </div>
    <div class="col-lg-12 col-sm-12" >
        <img src="{$icondirectory}{$icon}" alt="icon" />
    </div>
    <div class="col-lg-12 col-sm-12" style="height:20px;">
        &nbsp;
    </div>
    <div class="col-lg-12 col-sm-12" >
    
        <a href="index.php?action=showicons"><i class="fas  fa-caret-left menutopic"></i></a>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
            
        <form method="post" action="index.php?action=deleteicon" style="display:inline;margin:0;">
                
        <input type="hidden" name="csrf_token" value="{$csrf_token}">
                
        <input type="hidden" name="id" value="{$icon}">
                
        <button type="submit" style="background:none;border:0;padding:0;margin:0;color:inherit;font:inherit;cursor:pointer;"><i class="fas  fa-trash menutopic"></i></button>
            
        </form>
    </div>
</div>