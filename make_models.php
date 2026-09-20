$models = ['Customer', 'User', 'Property', 'Invoice', 'CanvassPin', 'CustomerPhone', 'CustomerEmail', 'OnboardingChecklist', 'EmployeeOnboardingTask', 'EmployeeDocument', 'NotificationQueue', 'ContactLog', 'InternalNote', 'Notification', 'TrainingCourse', 'EmployeeCertification', 'ChemicalApplicationLog', 'CustomerTechnicianRestriction'];

foreach($models as $model) {
    $path = "app/Models/{$model}.php";
    if (!file_exists($path)) {
        $content = "<?php\n\nnamespace App\Models;\n\nuse Illuminate\Database\Eloquent\Factories\HasFactory;\nuse Illuminate\Database\Eloquent\Model;\n\nclass {$model} extends Model\n{\n    use HasFactory;\n    protected \$guarded = [];\n}\n";
        file_put_contents($path, $content);
        echo "Created {$model}\n";
    }
}
