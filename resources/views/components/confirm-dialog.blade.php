{{--
    Shared confirmation dialog. Any form with data-confirm opens it on submit:
      data-confirm="Body text"            (required)
      data-confirm-title="Finalize …?"    (optional, defaults to "Are you sure?")
      data-confirm-button="Finalize"      (optional, defaults to "Confirm")
      data-confirm-tone="danger"          (optional, red confirm button)
--}}
<dialog data-confirm-dialog aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-body"
    class="confirm-dialog m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-rule bg-white p-0 text-ink shadow-xl">
    <form method="dialog" class="p-5">
        <h2 id="confirm-dialog-title" data-confirm-title class="text-base font-semibold">Are you sure?</h2>
        <p id="confirm-dialog-body" data-confirm-body class="mt-2 text-sm leading-6 text-ink-soft"></p>
        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <button value="cancel" class="btn btn-quiet" autofocus>Cancel</button>
            <button value="confirm" data-confirm-accept class="btn btn-primary">Confirm</button>
        </div>
    </form>
</dialog>
