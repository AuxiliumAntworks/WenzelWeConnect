<?php
declare(strict_types=1);
use App\Admin\Layout;
use App\Admin\Ui;

page_back_action('/system/controlling/budget','Zurück zur Übersicht');
Layout::pageStart('Budgetplanung','Planungsjahr nicht verfügbar',$user,'Controlling');
echo Ui::alert((string)$message,'warning');
Layout::pageEnd();
