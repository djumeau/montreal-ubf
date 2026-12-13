<div>
    <button type="submit"
        {{ $attributes-> merge([ 'class' => 'w-full px-4 py-2 bg-btn hover:bg-btn-hover text-white font-base rounded outline-1 outline-btn-line hover:outline-2 focus:shadow-outline cursor-pointer disabled:opacity-50 disabled:cursor-wait']) }}>

        {{ $slot }}

    </button>
</div>
