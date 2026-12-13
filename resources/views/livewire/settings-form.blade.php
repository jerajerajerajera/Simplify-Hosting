{{-- No <form>: in Simplify settings this sits inside Simplify's own form. Save comes from the title bar. --}}
<div>
    <div data-simplify-unsaved="data" data-simplify-save="save">
        {{ $this->form }}
    </div>
    {{-- Without Simplify (Hosting's own settings page): the same "Changes made" bar and the question before leaving. --}}
    @include('simplify-hosting::partials.unsaved', ['watch' => 'data', 'save' => 'save'])
</div>
