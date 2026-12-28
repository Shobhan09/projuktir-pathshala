{{-- "Edit website" and "Orders" in the menu of the admin area: app/Site/AddMenuItem.php --}}
<li class="{{ request()->routeIs('admin.website.*') && ! request()->routeIs('admin.website.orders') ? 'active' : '' }}">
    <a href="{{ route('admin.website.index') }}" class="nav-link">
        <i class="fas fa-edit"></i><span>{{ \App\Site\AdminLanguage::pick('ওয়েবসাইট এডিট', 'Edit website') }}</span>
    </a>
</li>
<li class="{{ request()->routeIs('admin.website.orders') ? 'active' : '' }}">
    <a href="{{ route('admin.website.orders') }}" class="nav-link">
        <i class="fas fa-receipt"></i><span>{{ \App\Site\AdminLanguage::pick('অর্ডার', 'Orders') }}</span>
    </a>
</li>
