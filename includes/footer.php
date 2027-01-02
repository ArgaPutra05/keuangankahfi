        </main>
    </div>
</div>

<!-- Modal Preview Foto Nota -->
<div id="receiptModal" style="display:none;position:fixed;inset:0;background:rgba(11,11,12,0.8);z-index:100;align-items:center;justify-content:center;padding:20px;" onclick="if(event.target===this)this.style.display='none';">
    <div style="background:#FFFFFF;border:2px solid #FACC15;border-radius:10px;max-width:720px;max-height:90vh;overflow:auto;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <strong>Preview Foto Nota</strong>
            <button type="button" class="btn btn-dark btn-sm" onclick="document.getElementById('receiptModal').style.display='none';">Tutup &times;</button>
        </div>
        <img id="receiptModalImg" src="" alt="Foto Nota" style="max-width:100%;height:auto;border-radius:6px;border:1px solid #0B0B0C;">
    </div>
</div>

<script src="../assets/js/app.js?v=3"></script>
</body>
</html>
