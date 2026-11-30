import * as React from "react";
import MaterialGrid, {
  MaterialGridItemProps
} from "../../../components/material-grid/MaterialGrid";
<<<<<<< HEAD
import { useText } from "../../../core/utils/text";
import { useConfig } from "../../../core/utils/config";
=======
>>>>>>> 2026.48.0

export type MaterialGridManualProps = {
  materials: MaterialGridItemProps[];
  title?: string;
  description?: string;
  useShowAllButton?: boolean;
};

const MaterialGridManual: React.FC<MaterialGridManualProps> = ({
  materials,
  title,
  description,
  useShowAllButton
}) => {
<<<<<<< HEAD
  const t = useText();
  const buttonText = t("buttonText");
  const config = useConfig();
  const buttonLink = config("showAllLinkConfig");

=======
>>>>>>> 2026.48.0
  return (
    <MaterialGrid
      title={title}
      description={description}
      materials={materials}
<<<<<<< HEAD
      buttonText={buttonText}
      buttonLink={buttonLink}
=======
      useShowAllButton={useShowAllButton}
      initialMaximumDisplay={useShowAllButton ? undefined : materials.length}
>>>>>>> 2026.48.0
    />
  );
};
export default MaterialGridManual;
